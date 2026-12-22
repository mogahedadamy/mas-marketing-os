<?php

namespace App\Http\Controllers;

use App\Modules\LinkedIn\LinkedInConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class LinkedInController
{
    public function connect(Request $request, LinkedInConnection $connection): Response
    {
        try {
            return Inertia::location($connection->begin($request->user()->id, $request->session()->getId(), $request->input('purpose', 'identity')));
        } catch (Throwable) {
            return $this->failure();
        }
    }

    public function callback(Request $request, LinkedInConnection $connection): RedirectResponse
    {
        // Never put the callback code into Laravel's intended URL or previous GET URL.
        $query = $request->query->all();
        $request->query->replace([]);
        $request->server->set('QUERY_STRING', '');
        $request->server->set('REQUEST_URI', '/linkedin/callback');
        if (! $request->user()) {
            return redirect()->route('login')->header('Referrer-Policy', 'no-referrer');
        }
        try {
            if ($connection->finish($request->user()->id, $request->session()->getId(), $query)) {
                return redirect()->route('dashboard')->with('success', 'تم التحقق من الهوية. راجع الصلاحيات في مركز الاتصال.')
                    ->header('Referrer-Policy', 'no-referrer');
            }
        } catch (Throwable) {
            // Provider responses and transport errors may contain credentials.
        }

        return $this->failure();
    }

    public function disconnect(Request $request, LinkedInConnection $connection): RedirectResponse
    {
        $connection->disconnect($request->user()->id);

        return redirect()->route('dashboard')->with('success', 'تم حذف الربط المحلي. يمكنك إلغاء إذن التطبيق من إعدادات LinkedIn.');
    }

    private function failure(): RedirectResponse
    {
        $message = 'تعذّر ربط LinkedIn. لم يُحفظ اتصال جديد. راجع الحساب والصلاحيات والإيقاف العام.';

        return redirect()->route('dashboard')->withErrors(['linkedin' => $message])
            ->with('error', $message)->header('Referrer-Policy', 'no-referrer');
    }
}
