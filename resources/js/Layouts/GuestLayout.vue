<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <!-- Navigation -->
        <nav class="bg-white border-b border-gray-100">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between h-16">
                    <div class="flex items-center">
                        <!-- Logo -->
                        <Link :href="route('videos.index')" class="flex items-center">
                            <span class="text-xl font-bold text-purple-600">
                                🎬 Video Frame Splitter
                            </span>
                        </Link>
                    </div>

                    <!-- Navigation Links -->
                    <div class="flex items-center space-x-4">
                        <Link
                            :href="route('login')"
                            class="text-gray-700 hover:text-purple-600 px-3 py-2 rounded-md text-sm font-medium transition"
                        >
                            Accedi
                        </Link>
                        <Link
                            :href="route('register')"
                            class="bg-purple-600 text-white hover:bg-purple-700 px-4 py-2 rounded-lg text-sm font-medium transition"
                        >
                            Registrati
                        </Link>
                    </div>
                </div>
            </div>
        </nav>

        <!-- Page Content -->
        <main>
            <slot />
        </main>

        <!-- Footer -->
        <footer class="bg-white border-t border-gray-200 mt-12">
            <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                <div class="text-center text-sm text-gray-500">
                    <p>Video Frame Splitter - Estrai frame dai tuoi video in pochi click</p>
                    <p class="mt-2">
                        Registrati per ottenere più elaborazioni giornaliere e funzionalità avanzate
                    </p>
                </div>
            </div>
        </footer>
    </div>
</template>
