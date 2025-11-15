<?php
// app/Http/Requests/UploadVideoRequest.php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = $this->user();

        // Get limits based on auth status
        if ($user) {
            $maxSize = $user->getMaxVideoSize() / 1024;
            $maxFps = $user->getMaxFps();
        } else {
            $maxSize = config('limits.video.size.free', 209715200) / 1024;
            $maxFps = config('limits.video.fps.free', 2);
        }

        return [
            'video' => [
                'required',
                'file',
                'mimes:mp4,mov,avi,mkv,webm,mpeg',
                "max:{$maxSize}",
            ],
            'mode' => ['required', Rule::in(['fps', 'interval'])],
            'fps' => [
                'required_if:mode,fps',
                'nullable',
                'numeric',
                'min:0.1',
                "max:{$maxFps}",
            ],
            'interval_seconds' => [
                'required_if:mode,interval',
                'nullable',
                'numeric',
                'min:0.1',
                'max:60',
            ],
            'format' => ['required', Rule::in(['png', 'jpg'])],
            'resize_width' => ['nullable', 'integer', 'min:100', 'max:3840'],
            'resize_height' => ['nullable', 'integer', 'min:100', 'max:2160'],
        ];
    }

    public function messages(): array
    {
        return [
            'video.required' => 'Please select a video file.',
            'video.file' => 'The uploaded file must be a valid video.',
            'video.mimes' => 'Only MP4, MOV, AVI, MKV, WebM, and MPEG formats are allowed.',
            'video.max' => 'The video file is too large for your plan.',
            'mode.required' => 'Please select an extraction mode.',
            'mode.in' => 'Invalid extraction mode selected.',
            'fps.required_if' => 'FPS value is required when using FPS mode.',
            'fps.max' => 'Maximum FPS for your plan is :max.',
            'interval_seconds.required_if' => 'Interval is required when using interval mode.',
            'format.required' => 'Please select an output format.',
            'format.in' => 'Invalid output format selected.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $user = $this->user();

            // Check daily operations limit
            if (!$user->canProcessVideo()) {
                $validator->errors()->add(
                    'daily_limit',
                    'You have reached your daily limit of ' . $user->getMaxDailyOperations() . ' operations. Upgrade to Premium for unlimited processing.'
                );
            }

            // Check if both resize dimensions are provided or none
            if ($this->filled('resize_width') xor $this->filled('resize_height')) {
                $validator->errors()->add(
                    'resize',
                    'Both width and height must be provided for resizing.'
                );
            }
        });
    }
}
