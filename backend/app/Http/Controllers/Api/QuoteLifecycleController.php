<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\QuoteNote;
use App\Services\Quotes\QuoteLifecycle;
use App\Services\Quotes\QuotePdfService;
use App\Services\Quotes\QuotePresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class QuoteLifecycleController extends Controller
{
    public function generatePdf(Quote $quote, QuotePdfService $pdf)
    {
        $this->authorize('manage', $quote);
        $pdf->store($quote);

        return ['url' => url("/api/v1/quotes/{$quote->id}/pdf")];
    }

    /** Descarga el PDF: el de un borrador se genera en el momento; el de uno enviado es el que se envió. */
    public function downloadPdf(Quote $quote, QuotePdfService $pdf)
    {
        $this->authorize('manage', $quote);
        $path = $quote->generated_pdf_path;
        if ($quote->status === Quote::DRAFT || ! $path || ! Storage::disk('local')->exists($path)) {
            $path = $pdf->store($quote);
        }

        return response()->download(Storage::disk('local')->path($path), $pdf->filename($quote), ['Content-Type' => 'application/pdf']);
    }

    public function send(Request $request, Quote $quote, QuoteLifecycle $lifecycle, QuotePresenter $presenter)
    {
        $this->authorize('update', $quote);
        $data = $request->validate([
            'email' => ['required', 'email'],
            'message' => ['nullable', 'string', 'max:5000'],
        ]);
        $lifecycle->send($quote, $request->user(), $data['email'], $data['message'] ?? null);

        return $presenter->full($quote->fresh());
    }

    public function status(Request $request, Quote $quote, QuoteLifecycle $lifecycle, QuotePresenter $presenter)
    {
        $this->authorize('manage', $quote);
        $data = $request->validate([
            'status' => ['required', Rule::in([Quote::ACCEPTED, Quote::REJECTED])],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $lifecycle->decide($quote, $request->user(), $data['status'], $data['note'] ?? null);

        return $presenter->full($quote->fresh());
    }

    public function newVersion(Request $request, Quote $quote, QuoteLifecycle $lifecycle, QuotePresenter $presenter)
    {
        $this->authorize('manage', $quote);

        return response()->json($presenter->full($lifecycle->newVersion($quote, $request->user())), 201);
    }

    public function duplicate(Request $request, Quote $quote, QuoteLifecycle $lifecycle, QuotePresenter $presenter)
    {
        $this->authorize('manage', $quote);

        return response()->json($presenter->full($lifecycle->duplicate($quote, $request->user())), 201);
    }

    public function addNote(Request $request, Quote $quote, QuotePresenter $presenter)
    {
        $this->authorize('manage', $quote);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        QuoteNote::create(['quote_id' => $quote->id, 'user_id' => $request->user()->id, 'body' => $data['body']]);

        return $presenter->full($quote->fresh());
    }
}
