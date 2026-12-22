<?php

namespace App\Utils;

use App\Entity\Inventory;
use App\Entity\Period;
use App\Entity\Topic;
use App\Enums\ListType;
use App\Repository\InventoryRepository;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfReader\PageBoundaries;

class PDF
{
    const float CHARACTER_RATIO = 1.284;   // height of character / width of character

    const string TESTSTRING = 'The quick broWn fox jumps Over the lazy Dog';

    private const array ARIAL_COLUMNS = ['Föremål', 'Information', 'Beskrivning', 'Packinfo'];
    private const float MIN_CELL_FONT_SIZE = 3.0;

    private float $widthOfLetterAt10;
    private float $heigthOfLetterAt10;

    public function __construct
    (
        private readonly Fpdi   $Pdf,
        private readonly string $Dir,
        private readonly ?InventoryRepository $inventoryRepo = null,
    )
    {
        $this->Pdf->SetAutoPageBreak(false);
        $this->Pdf->setFont('Courier', '', 10);
        $this->widthOfLetterAt10 = $this->Pdf->GetStringWidth(self::TESTSTRING) / (float)mb_strlen(self::TESTSTRING);
        $this->heigthOfLetterAt10 = self::CHARACTER_RATIO * $this->widthOfLetterAt10;
    }

    public function createChecklist(Topic $topic, Coll $inventory, ListType $listType): string
    {
        return match ($listType) {
            ListType::INVENTERING => $this->createInventoryChecklist($topic, $inventory),
            ListType::PLOCK => $this->createPlockChecklist($topic, $inventory),
            ListType::PACK => $this->createPackChecklist($topic, $inventory),
            ListType::RETUR => $this->createReturnChecklist($topic, $inventory),
        };
    }

    private function createInventoryChecklist(Topic $topic, Coll $inventory): string
    {
        $entries = $inventory->filter(fn(Inventory $e) => $e->Quantity > 0)->toArray();
        usort($entries, fn(Inventory $a, Inventory $b) => ($a->ListRank <=> $b->ListRank) ?: ($a->id <=> $b->id));

        $columns = [
            // adds to 190
            ['Föremål', 105.0],
            ['Antal', 10.0],  //10
            ['Information', 65.0],
            ['', 10.0], //10
        ];

        $rows = array_map(function (Inventory $entry): array {
            $userInfo = ($entry->Item->UserInfo ?? '');
            $counted = str_contains(mb_strtolower($userInfo), 'räknas');

            return [
                $entry->Item->getMostSimpleLabel(),
                (string)$entry->Quantity,
                $userInfo,
                ['text' => '', 'fill' => $counted, 'align' => 'C'],
            ];
        }, $entries);

        return $this->renderChecklist($topic, ListType::INVENTERING, $columns, $rows);
    }

    private function createPlockChecklist(Topic $topic, Coll $inventory): string
    {
        $entries = $inventory->toArray();
        usort($entries, fn(Inventory $a, Inventory $b) =>
            strcmp((string)$a->Item->Placement, (string)$b->Item->Placement) ?: strcmp($a->Item->id, $b->Item->id)
        );

        $columns = [
            // adds to 190
            ['Plats', 10.0],
            ['ID', 10.0],
            ['Beskrivning', 155.0],
            ['Teman', 15.0],
        ];

        $rows = array_map(function (Inventory $entry) use ($topic): array {
            $topicIds = $this->inventoryRepo?->getBoxTopicIdsForItem($entry->Item) ?? [];
            $topicIds = array_values(array_filter($topicIds, fn(string $id): bool => $id !== $topic->id));
            $otherTopics = implode('-', array_map(fn(string $id): string => mb_strtoupper($id), $topicIds));

            return [
                $entry->Item->Placement ?? '',
                mb_strtoupper($entry->Item->id),
                $entry->Item->DetailedLabel ?? '',
                $otherTopics,
            ];
        }, $entries);

        return $this->renderChecklist($topic, ListType::PLOCK, $columns, $rows);
    }

    private function createPackChecklist(Topic $topic, Coll $inventory): string
    {
        $entries = $inventory->toArray();
        usort($entries, fn(Inventory $a, Inventory $b) => ($a->ListRank <=> $b->ListRank) ?: ($a->id <=> $b->id));

        $columns = [
            // adds to 190
            ['ID', 10.0],
            ['Beskrivning', 75.0],
            ['Antal', 10.0],
            ['Packinfo', 95.0],
        ];

        $rows = array_map(function (Inventory $entry): array {
            $staffInfo = array_filter($entry->Item->StaffInfo ?? [], fn($value): bool => $value !== null && $value !== '');

            return [
                mb_strtoupper($entry->Item->id),
                $entry->Item->DetailedLabel ?? '',
                (string)$entry->Quantity,
                implode('; ', array_map('strval', $staffInfo)),
            ];
        }, $entries);

        return $this->renderChecklist($topic, ListType::PACK, $columns, $rows);
    }

    private function createReturnChecklist(Topic $topic, Coll $inventory): string
    {
        $entries = $inventory->toArray();
        usort($entries, fn(Inventory $a, Inventory $b) => strcmp($a->Item->id, $b->Item->id));

        $columns = [
            // adds to 190
            ['ID', 10.0],
            ['Plats', 10.0],
            ['Beskrivning', 100.0],
        ];

        $rows = array_map(fn(Inventory $entry): array => [
            mb_strtoupper($entry->Item->id),
            $entry->Item->Placement ?? '',
           $entry->Item->DetailedLabel ?? '',
        ], $entries);

        return $this->renderChecklist($topic, ListType::RETUR, $columns, $rows);
    }

    /**
     * @param array<array{0: string, 1: float}> $columns
     * @param array<int, array<int, array{text: string, fill?: bool|null, align?: string}|string>> $rows
     */
    private function renderChecklist(Topic $topic, ListType $listType, array $columns, array $rows): string
    {
        $this->Pdf->AddPage('P', 'A4');
        $this->Pdf->SetTextColor(0, 0, 0);
        $this->Pdf->SetDrawColor(0, 0, 0);
        $this->Pdf->SetLineWidth(0.2);
        $this->Pdf->SetFillColor(255, 255, 255);

        $this->Pdf->SetFont('Courier', 'B', 12);
        $this->Pdf->SetXY(10, 8);
        $this->Pdf->Cell(190, 6, self::convert(mb_strtoupper($topic->id) . ' - ' . $listType->name));

        $header = array_map(fn(array $column): string => $column[0], $columns);
        $widths = array_map(fn(array $column): float => $column[1], $columns);
        $fonts = array_map(
            fn(array $column): string => in_array($column[0], self::ARIAL_COLUMNS, true) ? 'Arial' : 'Courier',
            $columns,
        );

        $this->drawChecklistTable($header, $widths, $fonts, $rows, 10, 18);

        return $this->Pdf->Output('S');
    }

    /**
     * @param string[] $header
     * @param float[] $widths
     * @param string[] $fonts
     * @param array<int, array<int, array{text: string, fill?: bool|null, align?: string}|string>> $rows
     */
    private function drawChecklistTable(array $header, array $widths, array $fonts, array $rows, float $x, float $y): void
    {
        $allRows = array_merge([$header], array_values($rows));
        $availableHeight = $this->Pdf->GetPageHeight() - $y - 10;

        $fontSize = 10.0;
        $layout = null;
        for ($candidate = 10.0; $candidate >= 1.5; $candidate -= 0.25) {
            $fontSize = $candidate;
            $layout = $this->computeChecklistLayout($allRows, $widths, $fonts, $fontSize);
            if ($layout['height'] <= $availableHeight) {
                break;
            }
        }

        $verticalPadding = $layout['verticalPadding'];

        foreach ($layout['rows'] as $rowIndex => $rowLayout) {
            $rowHeight = $rowLayout['height'];
            $cellX = $x;

            foreach ($widths as $columnIndex => $cellWidth) {
                $cell = $allRows[$rowIndex][$columnIndex] ?? '';
                if (is_array($cell)) {
                    $fill = $cell['fill'] ?? null;
                    $align = $cell['align'] ?? 'L';
                } else {
                    $fill = null;
                    $align = 'L';
                }

                $font = $fonts[$columnIndex] ?? 'Courier';
                $style = $rowIndex === 0 ? 'B' : '';
                $cellLayout = $rowLayout['cells'][$columnIndex] ?? ['lines' => [''], 'fontSize' => $fontSize];
                $cellFontSize = $cellLayout['fontSize'];
                $fontHeight = $cellFontSize * 25.4 / 72.0;
                $lineHeight = $fontHeight * 1.15;
                $this->Pdf->SetFont($font, $style, $cellFontSize);

                $this->Pdf->SetXY($cellX, $y);
                if ($fill === true) {
                    $this->Pdf->SetFillColor(255, 255, 255);
                    $this->Pdf->Cell($cellWidth, $rowHeight, '', 1, 0, $align, true);
                } elseif ($fill === false) {
                    $this->Pdf->SetFillColor(0, 0, 0);
                    $this->Pdf->Cell($cellWidth, $rowHeight, '', 1, 0, $align, true);
                    $this->Pdf->SetFillColor(255, 255, 255);
                } else {
                    $this->Pdf->Cell($cellWidth, $rowHeight, '', 1, 0, $align);
                }

                foreach ($cellLayout['lines'] as $lineIndex => $line) {
                    if ($line === '') {
                        continue;
                    }

                    $lineWidth = $this->Pdf->GetStringWidth($line);
                    $textX = match ($align) {
                        'C' => $cellX + ($cellWidth - $lineWidth) / 2.0,
                        'R' => $cellX + $cellWidth - 0.75 - $lineWidth,
                        default => $cellX + 0.75,
                    };
                    $baselineY = $y + $verticalPadding + $fontHeight * 0.8 + $lineIndex * $lineHeight;
                    $this->Pdf->Text($textX, $baselineY, $line);
                }

                $cellX += $cellWidth;
            }

            $y += $rowHeight;
        }
    }

    /**
     * @param array<int, array<int, array{text: string, fill?: bool|null, align?: string}|string>> $rows
     * @param float[] $widths
     * @param string[] $fonts
     * @return array{rows: array<int, array{cells: array<int, array{lines: string[], fontSize: float}>, height: float}>, height: float, verticalPadding: float}
     */
    private function computeChecklistLayout(array $rows, array $widths, array $fonts, float $fontSize): array
    {
        $verticalPadding = 0.6;
        $layoutRows = [];
        $totalHeight = 0.0;

        foreach ($rows as $rowIndex => $row) {
            $style = $rowIndex === 0 ? 'B' : '';
            $rowCells = [];
            $maxCellHeight = 0.0;

            foreach ($widths as $columnIndex => $cellWidth) {
                $cell = $row[$columnIndex] ?? '';
                $text = is_array($cell) ? (string)($cell['text'] ?? '') : (string)$cell;
                $font = $fonts[$columnIndex] ?? 'Courier';
                $cellLayout = $this->layoutChecklistCell($text, $font, $style, $fontSize, max(0.0, $cellWidth - 1.5));
                $rowCells[$columnIndex] = $cellLayout;

                $cellFontHeight = $cellLayout['fontSize'] * 25.4 / 72.0;
                $maxCellHeight = max(
                    $maxCellHeight,
                    count($cellLayout['lines']) * $cellFontHeight * 1.15,
                );
            }

            $rowHeight = max($maxCellHeight, $fontSize * 25.4 / 72.0 * 1.15) + 2 * $verticalPadding;
            $layoutRows[] = ['cells' => $rowCells, 'height' => $rowHeight];
            $totalHeight += $rowHeight;
        }

        return [
            'rows' => $layoutRows,
            'height' => $totalHeight,
            'verticalPadding' => $verticalPadding,
        ];
    }

    /**
     * @return array{lines: string[], fontSize: float}
     */
    private function layoutChecklistCell(string $text, string $font, string $style, float $baseFontSize, float $maxWidth): array
    {
        $converted = trim(self::convert($text));
        if ($converted === '') {
            return ['lines' => [''], 'fontSize' => $baseFontSize];
        }

        $this->Pdf->SetFont($font, $style, $baseFontSize);
        if ($this->Pdf->GetStringWidth($converted) <= $maxWidth) {
            return ['lines' => [$converted], 'fontSize' => $baseFontSize];
        }

        $words = preg_split('/\s+/', $converted) ?: [$converted];
        $allWordsFit = true;
        foreach ($words as $word) {
            if ($word !== '' && $this->Pdf->GetStringWidth($word) > $maxWidth) {
                $allWordsFit = false;
                break;
            }
        }

        if (!$allWordsFit) {
            $minFontSize = min($baseFontSize, self::MIN_CELL_FONT_SIZE);
            for ($candidate = $baseFontSize; $candidate >= $minFontSize; $candidate -= 0.25) {
                $this->Pdf->SetFont($font, $style, $candidate);
                if ($this->Pdf->GetStringWidth($converted) <= $maxWidth) {
                    return ['lines' => [$converted], 'fontSize' => $candidate];
                }
            }
        }

        $this->Pdf->SetFont($font, $style, $baseFontSize);
        return ['lines' => $this->wrapChecklistText($converted, $maxWidth), 'fontSize' => $baseFontSize];
    }

    /**
     * @return string[]
     */
    private function wrapChecklistText(string $convertedText, float $maxWidth): array
    {
        $convertedText = trim($convertedText);
        if ($convertedText === '') {
            return [''];
        }

        $words = preg_split('/\s+/', $convertedText) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if ($this->Pdf->GetStringWidth($candidate) <= $maxWidth) {
                $current = $candidate;
                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
                $current = '';
            }

            if ($this->Pdf->GetStringWidth($word) <= $maxWidth) {
                $current = $word;
                continue;
            }

            $chunks = $this->splitChecklistWord($word, $maxWidth);
            $last = array_pop($chunks);
            foreach ($chunks as $chunk) {
                $lines[] = $chunk;
            }
            $current = $last ?? '';
        }

        if ($current !== '' || $lines === []) {
            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * @return string[]
     */
    private function splitChecklistWord(string $word, float $maxWidth): array
    {
        $chunks = [];
        $current = '';
        $length = strlen($word);

        for ($i = 0; $i < $length; $i++) {
            $char = $word[$i];
            $candidate = $current . $char;
            if ($current !== '' && $this->Pdf->GetStringWidth($candidate) > $maxWidth) {
                $chunks[] = $current;
                $current = $char;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    public function createInvoices(): string
    {
        $this->Pdf->setSourceFile($this->Dir . '/templates/print/invoice.pdf');
        $pageId = $this->Pdf->importPage(1, PageBoundaries::MEDIA_BOX);

        $invoices = [$this->createMockInvoice()];

        foreach ($invoices as $invoice) {
            /** @var Invoice $invoice */
            $this->Pdf->AddPage();
            $this->Pdf->useTemplate($pageId);

            $this->writeDate($invoice->Date);
            $this->writeSchool($invoice->School);
            $this->writeNrOfBoxes($invoice->NrOfBoxes);
            $this->writeBoxText($invoice->BoxText);
            $this->writeBoxPrice($invoice->BoxPrice);
            $this->writeNrOfSeminars($invoice->NrOfSeminars);
            $this->writeSeminarText($invoice->SeminarText);
            $this->writeSeminarPrice($invoice->SeminarPrice);
            $this->writeTotal($invoice->Total);

        }
        return $this->Pdf->Output();

    }

    public function createAddressLabels(): string
    {
        //$this->Pdf->setSourceFile($this->Dir . '/templates/print/labels.pdf');
        //$pageId = $this->Pdf->importPage(1, PageBoundaries::MEDIA_BOX);

        $measurements = [
            'name' => [47.0, 8.0],
            'school' => [47.0, 7.0],
            'box_id' => [18.5, 4.5]
        ];

        $labels = $this->createMockLabels();

        foreach ($labels as $i => $label) {
            $index = $i % 24;
            if($index === 0) {
                $this->Pdf->AddPage();
            }
            /* ############# NAME  ##########  */
            [$nameX, $nameY] = $this->calculatePositionForLabel($index, 'name');
            [$wName, $hName] = $measurements['name'];

            $fontSize = $this->calculateFontSize($label['name'], $wName, $hName);
            $this->Pdf->SetFont('Courier', '', $fontSize);
            $this->Pdf->SetXY($nameX, $nameY);
            $this->Pdf->Cell($wName, $hName, self::convert($label['name']), align: 'C');

            /* ############# SCHOOL  ##########  */
            [$schoolX, $schoolY] = $this->calculatePositionForLabel($index, 'school');
            [$wSchool, $hSchool] = $measurements['school'];

            $fontSize = $this->calculateFontSize($label['school'], $wSchool, $hSchool);
            $this->Pdf->SetFont('Courier', 'B', $fontSize);
            $this->Pdf->SetXY($schoolX, $schoolY);
            $this->Pdf->Cell($wSchool, $hSchool, self::convert($label['school']), align: 'C');

            /* ############# BOX_ID  ##########  */
            [$boxX, $boxY] = $this->calculatePositionForLabel($index, 'box_id');
            [$wBox, $hBox] = $measurements['box_id'];

            $fontSize = $this->calculateFontSize($label['box_id'], $wBox, $hBox);
            $this->Pdf->SetFont('Courier', '', $fontSize);
            $this->Pdf->SetXY($boxX, $boxY);
            $this->Pdf->Cell($wName, $hName, self::convert($label['box_id']), align: 'L');
        }
        return $this->Pdf->Output();
    }

    private function calculatePositionForLabel(int $index, string $label): array
    {

        $col = $index % 3;
        $row = (int)($index / 3);

        $widthOfLabel = 70.2;
        $heightOfLabel = 36.2;

        $yOffset = 4.0;

        $placements = [
            'name' => [11.5, 5.5],
            'school' => [11.5, 15],
            'box_id' => [40.0, 26.0]
        ];

        return [
            $placements[$label][0] + ($col * $widthOfLabel),
            $yOffset + $placements[$label][1] + ($row * $heightOfLabel)
        ];
    }

    private function writeDate(string $date): void
    {
        $this->Pdf->SetXY(90, 62);
        $this->Pdf->SetFontSize(11);
        $this->Pdf->Cell(20, 3, $date);
    }

    private function writeSchool(string $school): void
    {
        $this->Pdf->SetXY(106, 84);
        $this->Pdf->SetFontSize(16);
        $this->Pdf->Cell(60, 5, self::convert($school));
    }

    private function writeNrOfBoxes(int $nrOfBoxes): void
    {
        $this->Pdf->SetXY(61, 120);
        $this->Pdf->SetFontSize(13);
        $this->Pdf->Cell(10, 3, $nrOfBoxes . ' st');
    }

    private function writeBoxText(array $boxText): void
    {
        $this->writeMultiRowText($boxText, 28, 124);
    }

    private function writeBoxPrice(string $boxPrice): void
    {
        $this->Pdf->SetXY(154, 123);
        $this->Pdf->SetFontSize(13);
        $this->Pdf->Cell(25, 3, $boxPrice . ' kr');

        $this->Pdf->SetXY(142, 175);
        $this->Pdf->SetFontSize(10);
        $this->Pdf->Cell(20, 3, $boxPrice . ' kr');
    }

    private function writeNrOfSeminars(int $nrOfSeminars): void
    {
        $this->Pdf->SetXY(79, 135);
        $this->Pdf->SetFontSize(13);
        $this->Pdf->Cell(10, 3, $nrOfSeminars . ' st');
    }

    private function writeSeminarText(array $seminarText): void
    {
        $this->writeMultiRowText($seminarText, 28, 139);
    }

    private function writeMultiRowText(array $multiRowText, float $xPos, float $yPos): void
    {
        $multiRowText = $this->splitIntoTwoBalancedArrays($multiRowText);
        $multiRowText = array_filter($multiRowText, fn($v) => count($v) > 0);
        $rowCount = count($multiRowText);

        if ($rowCount === 0) {
            return;
        }
        $multiRowText = array_map(fn($v) => implode(", ", $v), $multiRowText);
        if ($rowCount === 2) {
            $multiRowText[0] .= ',';
        }
        $height = 3.5;
        $width = 114.0;
        $fontSize = $this->calculateFontSize($multiRowText[0], $width, $height);
        $this->Pdf->SetFontSize($fontSize);

        $this->Pdf->SetXY($xPos, $yPos);
        $this->Pdf->Cell($width, $height, self::convert($multiRowText[0]));

        if (count($multiRowText) === 2) {
            $this->Pdf->SetXY($xPos, $yPos + $height);
            $this->Pdf->Cell($width, $height, self::convert($multiRowText[1]));
        }
    }

    private function writeSeminarPrice(int $seminarPrice): void
    {
        $this->Pdf->SetXY(154, 137);
        $this->Pdf->SetFontSize(13);
        $this->Pdf->Cell(25, 3, $seminarPrice . ' kr');

        $this->Pdf->SetXY(142, 179);
        $this->Pdf->SetFontSize(10);
        $this->Pdf->Cell(20, 3, $seminarPrice . ' kr');
    }

    private function writeTotal(int $total): void
    {
        $this->Pdf->SetXY(150, 154.5);
        $this->Pdf->SetFontSize(13);
        $this->Pdf->Cell(25, 3, $total);
    }

    private static function convert(string $text): string
    {
        return mb_convert_encoding($text, 'windows-1252', 'UTF-8');
    }

    private function calculateFontSize(string $text, float $maxWidth, float $maxHeight): int
    {
        $length = mb_strlen($text);
        if($length === 0){
            return 10;   // default size to avoid division by zero
        }

        $maxX = 10.0 * (($maxWidth / $this->widthOfLetterAt10) / $length);
        $maxY = 10.0 * ($maxHeight / $this->heigthOfLetterAt10);

        return (int)min($maxX, $maxY);
    }

    private function splitIntoTwoBalancedArrays(array $array): array
    {
        $return = [[], []];

        foreach ($array as $key => $item) {
            $index = $key % 2;
            $return[$index][] = $item;
        }

        return $return;
    }

    private function createMockInvoice(): Invoice
    {
        $i = new Invoice();

        $i->Date = '2024-11-14';

        $i->School = 'Råbergsskolan i samband med nya Steningehöjden';
        $i->NrOfBoxes = 2;
        $i->BoxText = ['Ingela Junered Rosén (1)', 'Ronja Cengiz Edstrand (1)'];
        $i->BoxPrice = 2500;

        $i->NrOfSeminars = 5;
        $i->SeminarText = ['Ingela Gustafsson', 'Jessica Jakobsson-Krånglin', 'Denise Tengerström', 'Reem Saba', 'Ronja Hourieh', 'Hans Evertsson', 'Adam Albertsson-Houdini', 'Sam Weiß', 'Rubiks Kubsson'];
        $i->SeminarPrice = 5000;

        $i->Total = 7500;

        return $i;
    }

    private function createMockLabels(): array
    {
        return [
            [
                'name' => 'Hans Bergsson',
                'school' => 'Steningehöjdens skola',
                'box_id' => 'KF:01:A'
            ], [
                'name' => 'Samuel Håkansson',
                'school' => 'Eddaskolan',
                'box_id' => 'BV:01'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ], [
                'name' => 'Hans Bergsson',
                'school' => 'Steningehöjdens skola',
                'box_id' => 'KF:01:A'
            ], [
                'name' => 'Samuel Håkansson',
                'school' => 'Eddaskolan',
                'box_id' => 'BV:01'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ], [
                'name' => 'Hans Bergsson',
                'school' => 'Steningehöjdens skola',
                'box_id' => 'KF:01:A'
            ], [
                'name' => 'Samuel Håkansson',
                'school' => 'Eddaskolan',
                'box_id' => 'BV:01'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ], [
                'name' => 'Hans Bergsson',
                'school' => 'Steningehöjdens skola',
                'box_id' => 'KF:01:A'
            ], [
                'name' => 'Samuel Håkansson',
                'school' => 'Eddaskolan',
                'box_id' => 'BV:01'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ], [
                'name' => 'Hans Bergsson',
                'school' => 'Steningehöjdens skola',
                'box_id' => 'KF:01:A'
            ], [
                'name' => 'Samuel Håkansson',
                'school' => 'Eddaskolan',
                'box_id' => 'BV:01'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ], [
                'name' => 'Hans Bergsson',
                'school' => 'Steningehöjdens skola',
                'box_id' => 'KF:01:A'
            ], [
                'name' => 'Samuel Håkansson',
                'school' => 'Eddaskolan',
                'box_id' => 'BV:01'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ], [
                'name' => 'Hans Bergsson',
                'school' => 'Steningehöjdens skola',
                'box_id' => 'KF:01:A'
            ], [
                'name' => 'Samuel Håkansson',
                'school' => 'Eddaskolan',
                'box_id' => 'BV:01'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ], [
                'name' => 'Hans Bergsson',
                'school' => 'Steningehöjdens skola',
                'box_id' => 'KF:01:A'
            ], [
                'name' => 'Samuel Håkansson',
                'school' => 'Eddaskolan',
                'box_id' => 'BV:01'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ], [
                'name' => 'Hans Bergsson',
                'school' => 'Steningehöjdens skola',
                'box_id' => 'KF:01:A'
            ], [
                'name' => 'Samuel Håkansson',
                'school' => 'Eddaskolan',
                'box_id' => 'BV:01'
            ], [
                'name' => 'Ingrid Julisson-Merlin av Sandeberg',
                'school' => 'Råbergsskolan',
                'box_id' => 'KF:11:A'
            ],
        ];
    }
}