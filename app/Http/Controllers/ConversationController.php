<?php

namespace App\Http\Controllers;

use App\Modules\Orchestration\SubmitWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

    public function message(Request $request, SubmitWork $work, int $conversation): RedirectResponse
    {
        $owned = $request->user()->conversations()->findOrFail($conversation);
        $data = $request->validate([
            'content' => ['required', 'string', 'max:4000'],
            'expected_mode' => ['nullable', 'in:mock,ai'],
            'expected_provider' => ['nullable', 'string', 'max:30'],
            'expected_model' => ['nullable', 'string', 'max:100'],
        ]);

        $work->submit($owned, $data['content'], $data);

        return redirect()->route('dashboard', ['conversation' => $owned->id]);
    }
}
