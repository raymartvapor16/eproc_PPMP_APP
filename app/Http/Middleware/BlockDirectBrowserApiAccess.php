<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockDirectBrowserApiAccess
{
    /**
     * API paths that are legitimately opened directly in a browser tab,
     * downloaded as files, or loaded as media assets.
     *
     * @var array<int, string>
     */
    protected array $allowedDirectPaths = [
        'api/oppmo-team-photo/*',
        'api/profile/photo',
        'api/profile/signature',
        'api/users/*/avatar',
        'api/users/*/signature',
        'api/users/*/authorization-letter',
        'api/users/*/pnpki-proof',
        'api/supplier-evaluation/purchase-orders/*/pdf',
        'api/supplier-evaluation/pdfs/*/file',
        'api/supplier-evaluation/activity-logs/export',
        'api/system-requests/*/attachment',
        'api/ppmps/*/attachments/*/download',
        'api/ppmps/*/attachments/*/view',
        'api/pims/purchase-requests/*/attachments/*/download',
        'api/fund-sources/export',
        'api/database-backup/download',
        'api/super-admin/scheduled-backups/*/download',
    ];

    protected function isDirectBrowserNavigation(Request $request): bool
    {
        if (!$request->isMethod('GET')) {
            return false;
        }

        if ($request->expectsJson() || $request->ajax()) {
            return false;
        }

        $secFetchMode = strtolower((string) $request->header('Sec-Fetch-Mode', ''));
        if ($secFetchMode === 'navigate') {
            return true;
        }

        $accept = strtolower((string) $request->header('Accept', ''));

        return str_contains($accept, 'text/html');
    }

    protected function isAllowedDirectEndpoint(Request $request): bool
    {
        foreach ($this->allowedDirectPaths as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        return false;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->is('api/*')
            && $this->isDirectBrowserNavigation($request)
            && !$this->isAllowedDirectEndpoint($request)
        ) {
            return FormatBrowserAuthErrorResponse::makeHtmlResponse(
                $request,
                403,
                'Direct browser access to internal API endpoints is restricted. Please use the official E-Procurement application interface.'
            );
        }

        return $next($request);
    }
}
