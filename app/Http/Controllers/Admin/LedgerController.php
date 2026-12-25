<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{JournalEntry, JournalLine};
use App\Services\CompanyLedger;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LedgerController extends Controller
{
    public function __invoke(Request $request)
    {
        $filters = $request->validate(['through' => ['nullable', 'date_format:Y-m-d']]);
        $through = $filters['through'] ?? today()->toDateString();

        $balances = JournalLine::query()->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereDate('journal_entries.posting_date', '<=', $through)
            ->select('journal_entries.currency', 'journal_lines.account')
            ->selectRaw('SUM(journal_lines.debit_minor) AS debit, SUM(journal_lines.credit_minor) AS credit')
            ->groupBy('journal_entries.currency', 'journal_lines.account')
            ->orderBy('journal_entries.currency')->orderBy('journal_lines.account')->get()
            ->map(fn ($line) => [
                'currency' => $line->currency,
                'account' => CompanyLedger::ACCOUNTS[$line->account] ?? $line->account,
                'debit' => (int) $line->debit,
                'credit' => (int) $line->credit,
            ]);

        return Inertia::render('admin/ledger', [
            'through' => $through,
            'balances' => $balances,
            'entries' => JournalEntry::whereDate('posting_date', '<=', $through)
                ->with('lines')->orderByDesc('posting_date')->latest('id')->paginate(25)->withQueryString(),
            'accounts' => CompanyLedger::ACCOUNTS,
        ]);
    }
}
