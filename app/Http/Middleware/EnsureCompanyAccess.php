<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Services\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(CompanyContext::class);
        $user = $request->user();
        $company = $user?->company;
        abort_unless($company?->is_active, 403, 'Company access is unavailable.');

        $branchId = $user->branch_id ? (int) $user->branch_id : null;
        abort_if($branchId && !Branch::whereKey($branchId)->where('company_id', $company->id)->exists(), 403);

        abort_if($branchId && $request->routeIs('admin.ledger', 'admin.branches.*', 'admin.company.team.*'), 403);

        if ($user->access_role_id) {
            \App\Services\AccessMatrix::check($request, $user);
        }
        if ($company->isPrimary()) {
            return $context->run($company->id, fn () => $next($request), $branchId);
        }

        abort_unless($user->hasAnyRole(['Company Admin', 'Company Staff']), 403);

        $resource = $request->route('resource');
        $document = $request->route('type');
        if (!$user->access_role_id && $user->reviewOnly('quotations')) {
            abort_if($request->routeIs('admin.inquiries.quote', 'admin.quotations.details', 'admin.quotations.reopen')
                || ($resource === 'quotations' && !$request->isMethod('GET'))
                || ($document === 'quotation' && $request->routeIs('admin.documents.send')), 403);
        }
        if (!$user->access_role_id && $user->reviewOnly('invoices')) {
            abort_if($request->routeIs('admin.quotations.billing*', 'admin.quotations.fulfil', 'admin.quotations.invoice', 'admin.invoices.issue', 'admin.invoices.void')
                || ($resource === 'invoices' && !$request->isMethod('GET'))
                || ($document === 'invoice' && $request->routeIs('admin.documents.send')), 403);
        }

        // Only company-scoped modules are enabled for client accounts.
        $allowed = $request->routeIs('admin.dashboard', 'admin.access.*', 'admin.company.team.*', 'admin.ledger', 'admin.branches.*')
            || $request->routeIs('admin.inquiries.*', 'admin.quotations.*', 'admin.invoices.*', 'admin.payments.*', 'admin.documents.*', 'admin.procurement.*')
            || ($request->routeIs('admin.resources.*') && in_array(
                $request->route('resource'),
                ['vendors', 'customers', 'business', 'products', 'categories', 'inquiries', 'quotations', 'invoices', 'payments'],
                true,
            ));

        abort_unless($allowed, 403);

        return $context->run($company->id, fn () => $next($request), $branchId);
    }
}
