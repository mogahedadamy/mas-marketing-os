<?php

namespace App\Http\Controllers;

use App\Modules\Intent\MessageIntent;
use App\Modules\Intent\SubmitRoutedMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ConversationController
{
    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['nullable', 'string', 'max:120']]);
        $conversation = $request->user()->conversations()->create([
            'title' => trim($data['title'] ?? '') ?: 'محادثة جديدة',
        ]);

        return redirect()->route('dashboard', ['conversation' => $conversation->id]);
    }

    public function message(Request $request, SubmitRoutedMessage $work, int $conversation): RedirectResponse
    {
        $owned = $request->user()->conversations()->findOrFail($conversation);
        $data = $request->validate([
            'content' => ['required', 'string', 'max:4000'],
            'intent' => ['nullable', 'string', Rule::in(MessageIntent::choices())],
            'dialogue_consent' => ['nullable', 'boolean'],
            'expected_mode' => ['nullable', 'in:mock,ai'],
            'expected_provider' => ['nullable', 'string', 'max:30'],
            'expected_model' => ['nullable', 'string', 'max:100'],
            'expected_settings_version' => ['nullable', 'string', 'max:64'],
            'expected_brand_revision' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ]);

        $work->submit($owned, $data);

        return redirect()->route('dashboard', ['conversation' => $owned->id]);
    }
}
