<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\EmailMessage;
use App\Models\Quotation;
use App\Services\Audit;
use App\Services\CompanyContext;
use App\Services\DocumentPdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class SendDocumentEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(public int $messageId) {}

    public function handle(CompanyContext $context): void
    {
        $message = EmailMessage::withoutGlobalScope('company')->findOrFail($this->messageId);
        if ($message->status === 'sent') {
            return;
        }

        $company = Company::findOrFail($message->company_id);
        if (!$company->is_active) {
            $message->update(['status' => 'failed', 'failure_reason' => 'Company access is suspended.']);
            return;
        }

        $context->run($company->id, function () use ($message) {
            $document = $message->emailable()->with('items')->firstOrFail();
            $type = $document instanceof Quotation ? 'quotation' : 'invoice';
            $blocked = $type === 'quotation'
                ? ($document->requires_approval && !$document->approved_at)
                    || in_array($document->status, ['accepted', 'rejected', 'expired', 'superseded'], true)
                : $document->status === 'void' || ($document->billing_key && (!$document->approved_at || !$document->issued_at));

            if ($blocked) {
                $message->update(['status' => 'failed', 'failure_reason' => 'Document is unavailable or awaiting approval.']);
                return;
            }

            $url = route('public.'.$type, $document->public_token);
            $pdf = app(DocumentPdf::class)->render($document, $type, issuing: true)->output();
            Mail::html(nl2br(e($message->body)).'<p><a href="'.e($url).'">View document securely</a></p>', function ($mail) use ($message, $document, $pdf) {
                $mail->to($message->to)->subject($message->subject)->attachData($pdf, $document->number.'.pdf', ['mime' => 'application/pdf']);
            });

            $message->update(['status' => 'sent', 'sent_at' => now(), 'failure_reason' => null]);
            $document->newQuery()->whereKey($document->id)->whereIn('status', ['draft','issued'])->update(['status' => 'sent', 'sent_at' => now()]);
            Audit::record('email.sent', $document, [], ['email_message_id' => $message->id]);
        });
    }

    public function failed(\Throwable $exception): void
    {
        EmailMessage::withoutGlobalScope('company')->whereKey($this->messageId)
            ->where('status', '!=', 'sent')
            ->update(['status' => 'failed', 'failure_reason' => 'Document email failed. Check the mail transport and retry.']);
    }
}
