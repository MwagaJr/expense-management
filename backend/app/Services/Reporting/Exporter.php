<?php

namespace App\Services\Reporting;

use Barryvdh\DomPDF\Facade\Pdf;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

class Exporter
{
    public function download(array $report, string $name, string $format): Response
    {
        $file = "$name-report-".now()->format('Ymd').".$format";

        return $format === 'pdf'
            ? Pdf::loadView('financial-report', ['report' => $report])->setPaper('a4', count($report['columns']) > 6 ? 'landscape' : 'portrait')->download($file)
            : response()->download($this->xlsx($report), $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    private function xlsx(array $report): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $bold = (new Style)->withFontBold(true);
        $money = (new Style)->withFormat('#,##0.00');
        $boldMoney = $money->withFontBold(true);

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Report');
        $writer->addRow(new Row([new Cell\StringCell($report['title'], $bold)]));
        $writer->addRow(new Row([new Cell\StringCell("{$report['subtitle']} · amounts in {$report['currency']}", null)]));
        $writer->addRow(new Row([]));
        $writer->addRow(new Row(array_map(fn ($c) => new Cell\StringCell($c['label'], $bold), $report['columns'])));
        foreach ($report['rows'] as $row) {
            $writer->addRow($this->row($report['columns'], $row, null, $money));
        }
        $writer->addRow($this->row($report['columns'], ['__total' => true] + $report['totals'], $bold, $boldMoney));
        $writer->close();

        return $path;
    }

    /** Text is always written as text, so a merchant or name starting with "=" can never become a formula. */
    private function row(array $columns, array $row, ?Style $style, Style $money): Row
    {
        $cells = [];
        foreach ($columns as $i => $c) {
            $value = $i === 0 && isset($row['__total']) ? 'Total' : ($row[$c['key']] ?? null);
            $cells[] = match (true) {
                $value === null => new Cell\StringCell('', $style),
                $c['type'] === 'money' => new Cell\NumericCell((float) $value, $money),
                $c['type'] === 'count' => new Cell\NumericCell((int) $value, $style),
                default => new Cell\StringCell((string) $value, $style),
            };
        }

        return new Row($cells);
    }
}
