<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class SelectPublicCompany
{
    public function handle(Request $request, Closure $next, string $kind = 'site'): Response
    {
        $companies = Company::where('is_active', true);
        if ($kind === 'site') {
            $company = $companies->where('slug', Company::PRIMARY_SLUG)->firstOrFail();
        } else {
            $token = (string) $request->route('token');
            abort_unless(Str::isUuid($token), 404);

            $table = match ($kind) {
                'quotation' => 'quotations',
                'invoice' => 'invoices',
                default => abort(404),
            };
            $companyId = DB::table($table)->where('public_token', $token)->value('company_id');
            $company = $companies->findOrFail($companyId);
        }

        return app(CompanyContext::class)->run($company->id, fn () => $next($request));
    }
}
