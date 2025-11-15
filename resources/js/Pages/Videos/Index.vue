<script setup>
import { ref, computed } from 'vue';
import { Head, router, useForm, Link, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const page = usePage();

const props = defineProps({
    videos: Object,
    user_limits: Object,
    ffmpeg_available: Boolean,
    is_authenticated: Boolean,
});

// Form state
const form = useForm({
    video: null,
    mode: 'fps',
    fps: 1,
    interval_seconds: 1,
    format: 'jpg',
    resize_width: null,
    resize_height: null,
});

const uploadProgress = ref(0);
const isUploading = ref(false);
const processingVideoId = ref(null);
const pollInterval = ref(null);

// Computed
const canUpload = computed(() => {
    return props.user_limits.remaining_operations > 0;
});

const maxFileSizeMB = computed(() => {
    return Math.round(props.user_limits.max_size / 1024 / 1024);
});

const isPremium = computed(() => props.user_limits.is_premium);
const isGuest = computed(() => props.user_limits.plan === 'guest');
const planName = computed(() => {
    if (isGuest.value) return 'GUEST (FREE)';
    return props.user_limits.plan.toUpperCase();
});

// Methods
const handleFileChange = (event) => {
    const file = event.target.files[0];
    if (file) {
        form.video = file;

        // Check file size
        if (file.size > props.user_limits.max_size) {
            alert(`File troppo grande! Dimensione massima: ${maxFileSizeMB.value}MB`);
            form.video = null;
            event.target.value = '';
        }
    }
};

const submitForm = () => {
    if (!form.video) {
        alert('Seleziona un file video');
        return;
    }

    if (!canUpload.value) {
        alert('Hai raggiunto il limite giornaliero. Registrati o passa a Premium per continuare!');
        return;
    }

    isUploading.value = true;
    uploadProgress.value = 0;

    form.post(route('videos.store'), {
        forceFormData: true,
        onProgress: (progress) => {
            uploadProgress.value = Math.round((progress.percentage || 0));
        },
        onSuccess: (response) => {
            const videoId = response.props.flash?.video_id;
            if (videoId) {
                processingVideoId.value = videoId;
                startPolling(videoId);
            }

            form.reset();
            document.getElementById('video-input').value = '';
            isUploading.value = false;
        },
        onError: (errors) => {
            console.error('Upload errors:', errors);
            isUploading.value = false;

            // Show first error
            const firstError = Object.values(errors)[0];
            if (firstError) {
                alert(firstError);
            }
        },
    });
};

const startPolling = (videoId) => {
    if (pollInterval.value) {
        clearInterval(pollInterval.value);
    }

    pollInterval.value = setInterval(async () => {
        try {
            const response = await fetch(route('videos.status', videoId));
            const data = await response.json();

            if (data.status === 'completed' || data.status === 'failed') {
                clearInterval(pollInterval.value);
                pollInterval.value = null;
                processingVideoId.value = null;

                // Refresh the page to show updated video list
                router.reload({ only: ['videos'] });

                if (data.status === 'completed') {
                    alert('Elaborazione completata! Puoi scaricare i frame.');
                } else {
                    alert('Elaborazione fallita: ' + (data.error_message || 'Errore sconosciuto'));
                }
            }
        } catch (error) {
            console.error('Polling error:', error);
        }
    }, 3000);
};

const deleteVideo = (videoId) => {
    if (!confirm('Sei sicuro di voler eliminare questo video?')) {
        return;
    }

    router.delete(route('videos.destroy', videoId), {
        onSuccess: () => {
            alert('Video eliminato con successo');
        },
    });
};

const formatBytes = (bytes) => {
    if (!bytes) return 'N/A';
    const units = ['B', 'KB', 'MB', 'GB'];
    let size = bytes;
    let unitIndex = 0;

    while (size >= 1024 && unitIndex < units.length - 1) {
        size /= 1024;
        unitIndex++;
    }

    return `${size.toFixed(2)} ${units[unitIndex]}`;
};

const getStatusClass = (status) => {
    const classes = {
        queued: 'bg-blue-100 text-blue-800',
        processing: 'bg-yellow-100 text-yellow-800',
        completed: 'bg-green-100 text-green-800',
        failed: 'bg-red-100 text-red-800',
    };
    return classes[status] || 'bg-gray-100 text-gray-800';
};

const getStatusText = (status) => {
    const texts = {
        queued: 'In coda',
        processing: 'Elaborazione...',
        completed: 'Completato',
        failed: 'Fallito',
    };
    return texts[status] || status;
};
</script>

<template>
    <Head title="Video Frame Splitter" />

    <AuthenticatedLayout>
        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

                <!-- Guest Banner -->
                <div v-if="isGuest" class="mb-6 bg-gradient-to-r from-purple-50 to-blue-50 border border-purple-200 rounded-lg p-6">
                    <div class="flex items-start justify-between">
                        <div class="flex-1">
                            <h3 class="text-lg font-bold text-purple-900 mb-2">
                                👋 Benvenuto in Video Frame Splitter!
                            </h3>
                            <p class="text-sm text-purple-700 mb-3">
                                Stai usando la versione gratuita. Puoi elaborare fino a {{ user_limits.max_daily_operations }} video al giorno.
                            </p>
                            <div class="flex gap-3">
                                <Link
                                    href="/register"
                                    class="px-4 py-2 bg-purple-600 text-white text-sm rounded-lg hover:bg-purple-700 transition font-medium"
                                >
                                    Registrati Gratis
                                </Link>
                                <Link
                                    href="/login"
                                    class="px-4 py-2 bg-white text-purple-600 text-sm rounded-lg hover:bg-purple-50 transition font-medium border border-purple-200"
                                >
                                    Accedi
                                </Link>
                            </div>
                        </div>
                        <div class="ml-4 text-right">
                            <div class="text-3xl font-bold text-purple-600">
                                {{ user_limits.remaining_operations }}
                            </div>
                            <div class="text-xs text-purple-700">
                                video rimasti oggi
                            </div>
                        </div>
                    </div>
                </div>

                <!-- FFmpeg Warning -->
                <div v-if="!ffmpeg_available" class="mb-6 bg-red-50 border border-red-200 rounded-lg p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium text-red-800">FFmpeg non disponibile</h3>
                            <p class="mt-1 text-sm text-red-700">FFmpeg non è installato o non è accessibile. L'elaborazione video non funzionerà.</p>
                        </div>
                    </div>
                </div>

                <!-- Plan Info -->
                <div class="mb-6 bg-white rounded-lg shadow p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-lg font-medium text-gray-900">
                                Piano attuale:
                                <span :class="isPremium ? 'text-purple-600' : isGuest ? 'text-blue-600' : 'text-gray-600'">
                                    {{ planName }}
                                </span>
                            </h3>
                            <div class="mt-2 text-sm text-gray-600 space-y-1">
                                <p>• Durata massima: {{ user_limits.max_duration }}s ({{ Math.floor(user_limits.max_duration / 60) }}min)</p>
                                <p>• Dimensione massima: {{ formatBytes(user_limits.max_size) }}</p>
                                <p>• FPS massimo: {{ user_limits.max_fps }}</p>
                                <p v-if="!isPremium">• Operazioni rimanenti oggi: {{ user_limits.remaining_operations }} / {{ user_limits.max_daily_operations }}</p>
                                <p v-else class="text-purple-600 font-medium">• Operazioni illimitate ✨</p>
                            </div>
                        </div>
                        <div v-if="!isPremium && is_authenticated">
                            <button class="px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition">
                                Passa a Premium
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Upload Form -->
                <div class="bg-white rounded-lg shadow p-6 mb-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-6">Carica nuovo video</h2>

                    <form @submit.prevent="submitForm" class="space-y-6">
                        <!-- Video Upload -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Video File
                            </label>
                            <input
                                id="video-input"
                                type="file"
                                accept="video/mp4,video/quicktime,video/x-msvideo,video/x-matroska,video/webm"
                                @change="handleFileChange"
                                class="block w-full text-sm text-gray-900 border border-gray-300 rounded-lg cursor-pointer bg-gray-50 focus:outline-none"
                                :disabled="isUploading || !canUpload"
                            />
                            <p class="mt-1 text-xs text-gray-500">
                                Max {{ maxFileSizeMB }}MB. Formati: MP4, MOV, AVI, MKV, WebM
                            </p>
                        </div>

                        <!-- Mode Selection -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Modalità di estrazione
                            </label>
                            <div class="space-y-2">
                                <label class="flex items-center">
                                    <input
                                        v-model="form.mode"
                                        type="radio"
                                        value="fps"
                                        class="mr-2"
                                        :disabled="isUploading"
                                    />
                                    <span>FPS costante</span>
                                </label>
                                <label class="flex items-center">
                                    <input
                                        v-model="form.mode"
                                        type="radio"
                                        value="interval"
                                        class="mr-2"
                                        :disabled="isUploading"
                                    />
                                    <span>Frame ogni X secondi</span>
                                </label>
                            </div>
                        </div>

                        <!-- FPS / Interval Input -->
                        <div v-if="form.mode === 'fps'">
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                FPS (fotogrammi al secondo)
                            </label>
                            <input
                                v-model.number="form.fps"
                                type="number"
                                step="0.1"
                                min="0.1"
                                :max="user_limits.max_fps"
                                class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500"
                                :disabled="isUploading"
                            />
                            <p class="mt-1 text-xs text-gray-500">
                                Max {{ user_limits.max_fps }} FPS per il tuo piano
                            </p>
                        </div>

                        <div v-else>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Intervallo (secondi)
                            </label>
                            <input
                                v-model.number="form.interval_seconds"
                                type="number"
                                step="0.1"
                                min="0.1"
                                max="60"
                                class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500"
                                :disabled="isUploading"
                            />
                            <p class="mt-1 text-xs text-gray-500">
                                Estrai un frame ogni X secondi
                            </p>
                        </div>

                        <!-- Format Selection -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Formato output
                            </label>
                            <select
                                v-model="form.format"
                                class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500"
                                :disabled="isUploading"
                            >
                                <option value="jpg">JPG</option>
                                <option value="png">PNG</option>
                            </select>
                        </div>

                        <!-- Resize Options (Premium) -->
                        <div class="border-t pt-6">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-sm font-medium text-gray-700">
                                    Opzioni avanzate
                                </h3>
                                <span v-if="!isPremium" class="text-xs text-purple-600 font-medium">
                                    Solo Premium 👑
                                </span>
                            </div>

                            <div v-if="!isPremium" class="bg-purple-50 border border-purple-200 rounded-lg p-4 mb-4">
                                <p class="text-sm text-purple-800">
                                    🎨 Con Premium puoi ridimensionare automaticamente i frame estratti!
                                </p>
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Larghezza
                                    </label>
                                    <input
                                        v-model.number="form.resize_width"
                                        type="number"
                                        min="100"
                                        max="3840"
                                        placeholder="es. 1920"
                                        class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500"
                                        :disabled="isUploading || !isPremium"
                                    />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        Altezza
                                    </label>
                                    <input
                                        v-model.number="form.resize_height"
                                        type="number"
                                        min="100"
                                        max="2160"
                                        placeholder="es. 1080"
                                        class="block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-purple-500 focus:border-purple-500"
                                        :disabled="isUploading || !isPremium"
                                    />
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-gray-500">
                                Ridimensiona automaticamente i frame (lascia vuoto per dimensione originale)
                            </p>
                        </div>

                        <!-- Upload Progress -->
                        <div v-if="isUploading" class="space-y-2">
                            <div class="flex items-center justify-between text-sm text-gray-700">
                                <span>Caricamento...</span>
                                <span>{{ uploadProgress }}%</span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div
                                    class="bg-purple-600 h-2 rounded-full transition-all duration-300"
                                    :style="{ width: uploadProgress + '%' }"
                                ></div>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <button
                            type="submit"
                            :disabled="isUploading || !canUpload || !form.video"
                            class="w-full py-3 px-4 border border-transparent rounded-lg shadow-sm text-white bg-purple-600 hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-purple-500 disabled:bg-gray-400 disabled:cursor-not-allowed transition"
                        >
                            <span v-if="isUploading">Caricamento in corso...</span>
                            <span v-else-if="!canUpload">Limite giornaliero raggiunto</span>
                            <span v-else>Elabora Video</span>
                        </button>
                    </form>
                </div>

                <!-- Videos List -->
                <div class="bg-white rounded-lg shadow">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h2 class="text-xl font-semibold text-gray-900">I tuoi video</h2>
                    </div>

                    <div v-if="videos.data.length === 0" class="p-6 text-center text-gray-500">
                        Nessun video caricato. Carica il tuo primo video!
                    </div>

                    <div v-else class="divide-y divide-gray-200">
                        <div
                            v-for="video in videos.data"
                            :key="video.id"
                            class="p-6 hover:bg-gray-50 transition"
                        >
                            <div class="flex items-start justify-between">
                                <div class="flex-1">
                                    <div class="flex items-center space-x-3 mb-2">
                                        <h3 class="text-lg font-medium text-gray-900">
                                            {{ video.original_filename }}
                                        </h3>
                                        <span
                                            :class="getStatusClass(video.status)"
                                            class="px-2 py-1 text-xs font-medium rounded-full"
                                        >
                                            {{ getStatusText(video.status) }}
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm text-gray-600 mt-3">
                                        <div>
                                            <span class="font-medium">Modalità:</span>
                                            {{ video.mode === 'fps' ? `${video.fps} FPS` : `Ogni ${video.interval_seconds}s` }}
                                        </div>
                                        <div>
                                            <span class="font-medium">Formato:</span>
                                            {{ video.format.toUpperCase() }}
                                        </div>
                                        <div>
                                            <span class="font-medium">Durata:</span>
                                            {{ video.duration }}
                                        </div>
                                        <div>
                                            <span class="font-medium">Dimensione:</span>
                                            {{ video.filesize }}
                                        </div>
                                    </div>

                                    <div v-if="video.frames_count" class="mt-2 text-sm text-gray-600">
                                        <span class="font-medium">Frame estratti:</span>
                                        {{ video.frames_count }}
                                    </div>

                                    <div v-if="video.error_message" class="mt-2 text-sm text-red-600">
                                        <span class="font-medium">Errore:</span>
                                        {{ video.error_message }}
                                    </div>

                                    <div class="mt-2 text-xs text-gray-500">
                                        Caricato {{ video.created_at }}
                                    </div>
                                </div>

                                <div class="flex items-center space-x-2 ml-4">
                                    <a
                                        v-if="video.download_url"
                                        :href="video.download_url"
                                        class="px-4 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700 transition"
                                    >
                                        Scarica ZIP
                                    </a>

                                    <button
                                        @click="deleteVideo(video.id)"
                                        class="px-3 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 transition"
                                        title="Elimina"
                                    >
                                        🗑️
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Pagination -->
                    <div v-if="videos.links.length > 3" class="px-6 py-4 border-t border-gray-200">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-gray-700">
                                Mostrando <span class="font-medium">{{ videos.from }}</span> a
                                <span class="font-medium">{{ videos.to }}</span> di
                                <span class="font-medium">{{ videos.total }}</span> risultati
                            </div>

                            <div class="flex space-x-2">
                                <a
                                    v-for="(link, index) in videos.links"
                                    :key="index"
                                    :href="link.url"
                                    v-html="link.label"
                                    :class="[
                                        'px-3 py-2 text-sm border rounded-lg',
                                        link.active
                                            ? 'bg-purple-600 text-white border-purple-600'
                                            : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50',
                                        !link.url ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer'
                                    ]"
                                ></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
