<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Smalot\PdfParser\Parser;

class PayslipRecognitionService
{
    private array $titles = [];

    private const MONTHS = [
        'GENNAIO', 'FEBBRAIO', 'MARZO', 'APRILE', 'MAGGIO', 'GIUGNO',
        'LUGLIO', 'AGOSTO', 'SETTEMBRE', 'OTTOBRE', 'NOVEMBRE', 'DICEMBRE',
        'TREDICESIMA', 'QUATTORDICESIMA',
    ];

    public function recognize(string $path): ?array
    {
        return $this->inspect($path)['document'] ?? null;
    }

    public function inspect(string $path): array
    {
        try {
            $pdf = (new Parser)->parseFile($path);
            $pages = $pdf->getPages();
            $text = $pdf->getText();
        } catch (\Throwable) {
            return [];
        }

        $summary = preg_match('/RIEPILOGO\s+PER\s+AZIENDA/iu', $text);
        if (count($pages) > 1 && ($summary || preg_match('/(?:TREDICESIMA|QUATTORDICESIMA)\s*20\d{2}/iu', $text))) {
            // The combined upload must never be stored as an employee's document.
            return ['split_pages' => count($pages)];
        }
        if ($summary) {
            return ['summary' => true];
        }

        $document = $this->recognizeText($text);
        if ($document && $document['month'] > 12) {
            $document['title'] = $this->titles[$document['year']][$document['month']]
                ??= $this->extraSalaryTitle($document['year'], $document['month']);
        }

        return ['document' => $document];
    }

    private function extraSalaryTitle(int $year, int $month): string
    {
        $label = mb_strtolower(self::MONTHS[$month - 1]);
        $titles = DB::table('company_documents')->where('category', 'compensi')
            ->where('document_year', '<=', $year)
            ->where(fn ($query) => $query->whereRaw('LOWER(title) LIKE ?', ['%'.$label.'%'])
                ->orWhere('title', 'like', '%'.$month.'%'))
            ->select('document_year', 'title')->selectRaw('COUNT(*) AS frequency')
            ->groupBy('document_year', 'title')->orderByDesc('document_year')->orderByDesc('frequency')->get();

        foreach ($titles as $row) {
            if (preg_match('/^(?:compenso[ -]+)?(?:'.$label.'|'.$month.'(?:ª|a|ma|esima|°))(?: mensilit[àa])?[ -]+'.(int) $row->document_year.'$/iu', $row->title)) {
                return substr($row->title, 0, -4).$year;
            }
        }

        return 'Compenso '.ucfirst($label).' '.$year;
    }

    public function recognizeText(string $text): ?array
    {
        $period = implode('|', self::MONTHS);
        if (! preg_match('/('.$period.')\s*(20\d{2})/iu', $text, $periodMatch)) {
            return null;
        }

        // The employee row follows "Codice Dip. Cognome Nome Codice fiscale" in this payslip layout.
        if (! preg_match('/\b\d{4,8}\s+([A-ZÀ-Ý][A-ZÀ-Ý\s\'\-]{2,80}?)\s+([A-Z]{6}\d{2}[A-Z]\d{2}[A-Z]\d{3}[A-Z])\b/iu', $text, $personMatch)) {
            return null;
        }

        $month = array_search(mb_strtoupper($periodMatch[1]), self::MONTHS, true) + 1;
        $year = (int) $periodMatch[2];

        return [
            'name' => trim(preg_replace('/\s+/u', ' ', $personMatch[1])),
            'fiscal_code' => strtoupper($personMatch[2]),
            'month' => $month,
            'year' => $year,
            'title' => 'Compenso '.ucfirst(mb_strtolower(self::MONTHS[$month - 1])).' '.$year,
        ];
    }
}
