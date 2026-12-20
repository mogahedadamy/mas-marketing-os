<?php

namespace App\Http\Controllers;

use App\Modules\Workspace\WorkspaceView;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController
{
    public function __invoke(Request $request, WorkspaceView $view): Response
    {
        $id = $request->query('conversation');
        $conversationId = $id === null ? null : filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        abort_if($conversationId === false, 404);

        return Inertia::render('Dashboard', $view->dashboard($request->user(), $conversationId));
    }
}
