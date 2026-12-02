<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quotes\InterpretRequest;
use App\Models\Quote;
use App\Models\QuoteAssumption;
use App\Models\QuoteQuestion;
use App\Models\QuoteUnrecognized;
use App\Services\Interpretation\InterpretationService;
use App\Services\Interpretation\PdfTextExtractor;
use App\Services\Quotes\QuotePresenter;
use App\Services\Quotes\QuoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class QuoteInterpretationController extends Controller
{
    /** Crea un borrador desde el texto o el PDF del pedido, lo interpreta y lo calcula. */
    public function interpret(InterpretRequest $request, InterpretationService $service, PdfTextExtractor $pdf, QuotePresenter $presenter)
    {
        $text = trim((string) $request->input('text', ''));
        $tmpPath = null;
        if ($request->hasFile('file')) {
            $tmpPath = $request->file('file')->store('tmp', 'local');
            $pdfText = $pdf->extract(Storage::disk('local')->path($tmpPath));
            if ($pdfText === '') {
                Storage::disk('local')->delete($tmpPath);
                throw new BusinessException('El PDF no tiene texto seleccionable (parece escaneado). Los PDFs escaneados no están soportados: copiá el pedido como texto.');
            }
            $text = trim($text."\n".$pdfText);
        }

        $quote = $service->interpretAndCreate($request->user()->company, $request->user(), $text, [
            'customer_id' => $request->input('customer_id'),
            'title' => $request->input('title'),
        ]);

        if ($tmpPath) {
            $final = "quotes/{$quote->id}/pedido.pdf";
            Storage::disk('local')->move($tmpPath, $final);
            $quote->forceFill(['source_pdf_path' => $final])->save();
        }

        return response()->json($presenter->full($quote), 201);
    }

    public function sourcePdf(Quote $quote)
    {
        abort_unless($quote->source_pdf_path && Storage::disk('local')->exists($quote->source_pdf_path), 404);

        return response()->file(Storage::disk('local')->path($quote->source_pdf_path), ['Content-Type' => 'application/pdf']);
    }

    public function updateAssumption(Request $request, QuoteAssumption $quoteAssumption, QuoteService $service, QuotePresenter $presenter)
    {
        $quote = Quote::query()->findOrFail($quoteAssumption->quote_id);
        $this->authorize('update', $quote);
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['suggested', 'confirmed', 'corrected'])],
            'value' => ['nullable'],
            'text' => ['nullable', 'string', 'max:500'],
            'show_in_pdf' => ['nullable', 'boolean'],
        ]);
        if (! $request->has('value')) {
            unset($data['value']);
        }
        $service->updateAssumption($quote, $quoteAssumption, array_filter($data, fn ($v) => $v !== null) + (array_key_exists('value', $data) ? ['value' => $data['value']] : []));

        return $presenter->full($quote->fresh());
    }

    public function updateUnrecognized(Request $request, QuoteUnrecognized $quoteUnrecognized, QuotePresenter $presenter)
    {
        $quote = Quote::query()->findOrFail($quoteUnrecognized->quote_id);
        $this->authorize('update', $quote);
        $quoteUnrecognized->update($request->validate(['resolved' => ['required', 'boolean']]));

        return $presenter->full($quote->fresh());
    }

    public function updateQuestion(Request $request, QuoteQuestion $quoteQuestion, QuotePresenter $presenter)
    {
        $quote = Quote::query()->findOrFail($quoteQuestion->quote_id);
        $this->authorize('update', $quote);
        $quoteQuestion->update($request->validate(['resolved' => ['required', 'boolean']]));

        return $presenter->full($quote->fresh());
    }
}
