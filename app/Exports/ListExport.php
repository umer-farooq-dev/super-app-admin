<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ListExport implements FromView, ShouldAutoSize, WithEvents, WithHeadings, WithStyles
{
    use Exportable;

    protected $data;

    public function __construct($data)
    {
        $this->data = $data;
    }

    public function view(): View
    {
        return view('file-exports.list', [
            'data' => $this->data,
        ]);
    }

    public function styles(Worksheet $sheet)
    {
        $last = $this->lastColumn();
        $filterRow = $this->infoCount() + 2;
        $headerRow = $filterRow + 1;
        $lastRow = $this->data['data']->count() + $headerRow;

        $sheet->getStyle("A2:{$last}{$filterRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$headerRow}:{$last}{$headerRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$headerRow}:{$last}{$headerRow}")->getFill()->applyFromArray([
            'fillType' => 'solid',
            'rotation' => 0,
            'color' => ['rgb' => '9F9F9F'],
        ]);

        $sheet->setShowGridlines(false);

        return [
            "A1:{$last}{$lastRow}" => [
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['argb' => '000000'],
                    ],
                ],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $last = $this->lastColumn();
                $filterRow = $this->infoCount() + 2;
                $headerRow = $filterRow + 1;
                $lastRow = $this->data['data']->count() + $headerRow;

                $event->sheet->getStyle("A1:{$last}1")
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER);
                $event->sheet->mergeCells("A1:{$last}1");
                $event->sheet->getRowDimension(1)->setRowHeight(50);
                $event->sheet->getDefaultRowDimension()->setRowHeight(30);

                for ($row = 2; $row <= $filterRow; $row++) {
                    $event->sheet->getStyle("A{$row}:B{$row}")
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                        ->setVertical(Alignment::VERTICAL_CENTER);
                    $event->sheet->getStyle("C{$row}:{$last}{$row}")
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                        ->setVertical(Alignment::VERTICAL_CENTER)
                        ->setWrapText(true);
                    $event->sheet->mergeCells("A{$row}:B{$row}");
                    $event->sheet->mergeCells("C{$row}:{$last}{$row}");
                    $event->sheet->getRowDimension($row)->setRowHeight(40);
                }

                $event->sheet->getStyle("A{$headerRow}:{$last}{$lastRow}")
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER);
            },
        ];
    }

    private function infoCount(): int
    {
        return count($this->data['info'] ?? []);
    }

    private function lastColumn(): string
    {
        return Coordinate::stringFromColumnIndex(max(3, count($this->data['data']->first() ?? [])));
    }

    public function headings(): array
    {
        return ['1'];
    }
}
