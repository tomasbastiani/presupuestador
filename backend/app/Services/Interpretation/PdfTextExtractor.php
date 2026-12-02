<?php

namespace App\Services\Interpretation;

use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Extrae el texto de un PDF con texto. Los PDFs escaneados (sin texto) devuelven "".
 */
class PdfTextExtractor
{
    public function extract(string $path): string
    {
        try {
            $text = (new Parser())->parseFile($path)->getText();
        } catch (Throwable) {
            return '';
        }
        $text = preg_replace("/[ \t]+/u", ' ', $text ?? '');
        $text = preg_replace("/\n{3,}/u", "\n\n", $text);

        return trim($text);
    }
}
