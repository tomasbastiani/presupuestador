<?php

namespace App\Mail;

use App\Models\Company;
use App\Models\Quote;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class QuoteMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Quote $quote, public string $pdfPath, public ?string $customMessage = null)
    {
    }

    public function build()
    {
        $company = Company::findOrFail($this->quote->company_id);
        $mail = $this->subject("Presupuesto {$this->quote->number} — {$company->name}")
            ->view('mail.quote', [
                'company' => $company,
                'quote' => $this->quote,
                'customMessage' => $this->customMessage,
            ])
            ->attachData(Storage::disk('local')->get($this->pdfPath), "Presupuesto-{$this->quote->number}-v{$this->quote->version}.pdf", ['mime' => 'application/pdf']);
        if ($company->email) {
            $mail->replyTo($company->email, $company->name);
        }

        return $mail;
    }
}
