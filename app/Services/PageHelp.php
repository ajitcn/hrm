<?php

namespace App\Services;

use Config\PageHelpCatalog;

final class PageHelp
{
    /** @return array{title: string, steps: array<string, string>, note: ?string} */
    public function guide(string $path, mixed $view = null): array
    {
        $route = trim($path, '/');
        $route = preg_replace('~^organization/[0-9]+(?=/|$)~', 'org', $route);
        $route = preg_replace('~(?<=/)[0-9]+(?=/|$)~', ':id', $route);
        $route = preg_replace('~^(org/payroll/drafts/:id/attendance/people/)[^/]+$~', '$1:id', $route);

        if ($route === 'org/payroll/preparation' && in_array($view, ['attendance', 'summary'], true)) {
            $route .= '@' . $view;
        }

        // Match only known routes. Identifiers and query values never enter the help text.
        foreach (PageHelpCatalog::GUIDES as $routes => $guide) {
            if (in_array($route, explode('|', $routes), true)) {
                return $this->format($guide);
            }
        }

        return $this->format(PageHelpCatalog::GENERAL);
    }

    private function format(array $guide): array
    {
        return ['title' => $guide[0], 'steps' => $guide[1], 'note' => $guide[2] ?? null];
    }
}
