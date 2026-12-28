<?php

declare(strict_types=1);

namespace {{namespace}}Http\Responses;

use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Keyring\Http\Responses\AuthenticatedResponse;

/**
 * Loads Filament in full after signing in or confirming on a React page.
 * Inertia would show the panel's HTML in a dialog instead.
 */
class PanelLoginResponse extends AuthenticatedResponse
{
    public function toResponse($request)
    {
        $response = parent::toResponse($request);

        if (! $response instanceof RedirectResponse || ! $request->hasHeader('X-Inertia')) {
            return $response;
        }

        $url = $response->getTargetUrl();

        return $this->isPanelUrl($url) ? Inertia::location($url) : $response;
    }

    private function isPanelUrl(string $url): bool
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        foreach (Filament::getPanels() as $panel) {
            $panelPath = trim($panel->getPath(), '/');

            if ($panelPath !== '' && ($path === $panelPath || str_starts_with($path, "{$panelPath}/"))) {
                return true;
            }
        }

        return false;
    }
}
