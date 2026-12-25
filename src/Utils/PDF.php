<?php

namespace App\Utils;

use App\Entity\Inventory;
use App\Entity\Period;
use App\Entity\Topic;
use App\Enums\ListType;
use App\Repository\InventoryRepository;
use Com\Tecnick\Pdf\Tcpdf;

class PDF
{
    const float CHARACTER_RATIO = 1.284;   // height of character / width of character

    const string TESTSTRING = 'The quick broWn fox jumps Over the lazy Dog';

    private const array ARIAL_COLUMNS = ['Föremål', 'Information', 'Beskrivning', 'Packinfo'];
    private const float MIN_CELL_FONT_SIZE = 3.0;

    private float $widthOfLetterAt10 = 0.0;
    private float $heigthOfLetterAt10 = 0.0;
    private readonly Tcpdf $Pdf;

    /** @var array<string, float> */
    private array $textWidthCache = [];

    public function __construct
    (
        private readonly string $Dir,
        private readonly ?InventoryRepository $inventoryRepo = null,
    )
    {
        $this->Pdf = new Tcpdf('mm', true, false, true, '', null, ['allowedPaths' => [$Dir]]);
    }

    private function ensureLetterMetrics(): void
    {
        if ($this->widthOfLetterAt10 > 0.0) {
            return;
        }
        $this->widthOfLetterAt10 = $this->measureTextWidth(self::TESTSTRING, 'Courier', '', 10.0) / (float)mb_strlen(self::TESTSTRING);
        $this->heigthOfLetterAt10 = self::CHARACTER_RATIO * $this->widthOfLetterAt10;
    }

    private function selectFont(string $family, string $style, float $size, bool $attach = true): void
    {
        $fontFamily = strcasecmp($family, 'Arial') === 0 ? 'helvetica' : strtolower($family);
        $font = $this->Pdf->font->insert($this->Pdf->pon, $fontFamily, $style, $size);
        if ($attach) {
            $this->Pdf->page->addContent($font['out']);
        }
    }

    private function measureTextWidth(string $text, string $family, string $style, float $size): float
    {
        if ($text === '') {
            return 0.0;
        }
        $cacheKey = $family . '|' . $style . '|' . $size . '|' . $text;
        if (isset($this->textWidthCache[$cacheKey])) {
            return $this->textWidthCache[$cacheKey];
        }

        $this->selectFont($family, $style, $size, false);
        $this->Pdf->getTextCell($text, 0, 0, 0, 0, drawcell: false);
        $width = $this->Pdf->getLastCellBBox()['w'];

        return $this->textWidthCache[$cacheKey] = $width;
    }

    private function drawTextLine(string $text, float $x, float $baselineY): void
    {
        if ($text === '') {
            return;
        }
        $this->Pdf->page->addContent($this->Pdf->getTextLine($text, $x, $baselineY));
    }

    private function drawRect(float $x, float $y, float $width, float $height, ?string $fillColor = null): void
    {
        $style = [
            'lineWidth' => 0.2,
            'lineColor' => '#000000',
        ];
        if ($fillColor !== null) {
            $style['fillColor'] = $fillColor;
            $mode = 'FD';
        } else {
            $mode = 'S';
        }
        // Isolate the fill/stroke colors in a graphics state so a filled cell does
        // not change the color used by subsequent text drawing.
        $this->Pdf->page->addContent(
            $this->Pdf->graph->getStartTransform()
            . $this->Pdf->graph->getRect($x, $y, $width, $height, $mode, ['all' => $style])
            . $this->Pdf->graph->getStopTransform()
        );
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
        $this->Pdf->addPage(['format' => 'A4', 'orientation' => 'P']);

        $this->selectFont('Courier', 'B', 12.0);
        $this->drawTextLine(mb_strtoupper($topic->id) . ' - ' . $listType->name, 10.4, 11.6);

        $header = array_map(fn(array $column): string => $column[0], $columns);
        $widths = array_map(fn(array $column): float => $column[1], $columns);
        $fonts = array_map(
            fn(array $column): string => in_array($column[0], self::ARIAL_COLUMNS, true) ? 'Arial' : 'Courier',
            $columns,
        );

        $this->drawChecklistTable($header, $widths, $fonts, $rows, 10, 18);

        return $this->Pdf->getOutPDFString();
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
        $availableHeight = 297.0 - $y - 10;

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
                $this->selectFont($font, $style, $cellFontSize);

                $fillColor = match ($fill) {
                    true => '#ffffff',
                    false => '#000000',
                    default => null,
                };
                $this->drawRect($cellX, $y, $cellWidth, $rowHeight, $fillColor);

                foreach ($cellLayout['lines'] as $lineIndex => $line) {
                    if ($line === '') {
                        continue;
                    }

                    $lineWidth = $this->measureTextWidth($line, $font, $style, $cellFontSize);
                    $textX = match ($align) {
                        'C' => $cellX + ($cellWidth - $lineWidth) / 2.0,
                        'R' => $cellX + $cellWidth - 0.75 - $lineWidth,
                        default => $cellX + 0.75,
                    };
                    $baselineY = $y + $verticalPadding + $fontHeight * 0.8 + $lineIndex * $lineHeight;
                    $this->selectFont($font, $style, $cellFontSize);
                    $this->drawTextLine($line, $textX, $baselineY);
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
        $converted = trim($text);
        if ($converted === '') {
            return ['lines' => [''], 'fontSize' => $baseFontSize];
        }

        if ($this->measureTextWidth($converted, $font, $style, $baseFontSize) <= $maxWidth) {
            return ['lines' => [$converted], 'fontSize' => $baseFontSize];
        }

        $words = preg_split('/\s+/', $converted) ?: [$converted];
        $allWordsFit = true;
        foreach ($words as $word) {
            if ($word !== '' && $this->measureTextWidth($word, $font, $style, $baseFontSize) > $maxWidth) {
                $allWordsFit = false;
                break;
            }
        }

        if (!$allWordsFit) {
            $minFontSize = min($baseFontSize, self::MIN_CELL_FONT_SIZE);
            for ($candidate = $baseFontSize; $candidate >= $minFontSize; $candidate -= 0.25) {
                if ($this->measureTextWidth($converted, $font, $style, $candidate) <= $maxWidth) {
                    return ['lines' => [$converted], 'fontSize' => $candidate];
                }
            }
        }

        return ['lines' => $this->wrapChecklistText($converted, $maxWidth, $font, $style, $baseFontSize), 'fontSize' => $baseFontSize];
    }

    /**
     * @return string[]
     */
    private function wrapChecklistText(string $convertedText, float $maxWidth, string $font, string $style, float $fontSize): array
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
            if ($this->measureTextWidth($candidate, $font, $style, $fontSize) <= $maxWidth) {
                $current = $candidate;
                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
                $current = '';
            }

            if ($this->measureTextWidth($word, $font, $style, $fontSize) <= $maxWidth) {
                $current = $word;
                continue;
            }

            $chunks = $this->splitChecklistWord($word, $maxWidth, $font, $style, $fontSize);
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
    private function splitChecklistWord(string $word, float $maxWidth, string $font, string $style, float $fontSize): array
    {
        $chunks = [];
        $current = '';
        $length = strlen($word);

        for ($i = 0; $i < $length; $i++) {
            $char = $word[$i];
            $candidate = $current . $char;
            if ($current !== '' && $this->measureTextWidth($candidate, $font, $style, $fontSize) > $maxWidth) {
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

    private function drawTextCell(
        string $font,
        string $style,
        float $fontSize,
        string $text,
        float $x,
        float $y,
        float $width = 0.0,
        float $height = 0.0,
        string $align = 'L',
    ): void {
        if ($text === '') {
            return;
        }

        $fontHeight = $fontSize * 25.4 / 72.0;
        $cellHeight = $height > 0.0 ? $height : $fontHeight;
        $baselineY = $y + ($cellHeight - $fontHeight) / 2.0 + $fontHeight * 0.8;

        $textX = $x;
        if ($width > 0.0 && $align !== 'L') {
            $textWidth = $this->measureTextWidth($text, $font, $style, $fontSize);
            $textX = match ($align) {
                'C' => $x + ($width - $textWidth) / 2.0,
                'R' => $x + $width - $textWidth,
                default => $x,
            };
        }

        $this->selectFont($font, $style, $fontSize);
        $this->drawTextLine($text, $textX, $baselineY);
    }

    public function createInvoices(): string
    {
        $sourceData = file_get_contents($this->Dir . '/templates/print/invoice.pdf');
        if ($sourceData === false) {
            throw new \RuntimeException('Could not read invoice template.');
        }
        $sourceId = $this->Pdf->setImportSourceData($sourceData);
        $pageTemplate = $this->Pdf->importPage($sourceId, 1, ['box' => 'MediaBox']);

        $invoices = [$this->createMockInvoice()];

        foreach ($invoices as $invoice) {
            /** @var Invoice $invoice */
            $this->Pdf->addPage(['format' => 'A4', 'orientation' => 'P']);
            $this->Pdf->useImportedPage($pageTemplate, 0, 0);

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

        return $this->Pdf->getOutPDFString();
    }

    public function createAddressLabels(): string
    {

        $measurements = [
            'name' => [47.0, 8.0],
            'school' => [47.0, 7.0],
            'box_id' => [18.5, 4.5]
        ];

        $labels = $this->createMockLabels();

        foreach ($labels as $i => $label) {
            $index = $i % 24;
            if($index === 0) {
                $this->Pdf->addPage(['format' => 'A4', 'orientation' => 'P']);
            }
            /* ############# NAME  ##########  */
            [$nameX, $nameY] = $this->calculatePositionForLabel($index, 'name');
            [$wName, $hName] = $measurements['name'];

            $fontSize = $this->calculateFontSize($label['name'], $wName, $hName);
            $this->drawTextCell('Courier', '', $fontSize, $label['name'], $nameX, $nameY, $wName, $hName, 'C');

            /* ############# SCHOOL  ##########  */
            [$schoolX, $schoolY] = $this->calculatePositionForLabel($index, 'school');
            [$wSchool, $hSchool] = $measurements['school'];

            $fontSize = $this->calculateFontSize($label['school'], $wSchool, $hSchool);
            $this->drawTextCell('Courier', 'B', $fontSize, $label['school'], $schoolX, $schoolY, $wSchool, $hSchool, 'C');

            /* ############# BOX_ID  ##########  */
            [$boxX, $boxY] = $this->calculatePositionForLabel($index, 'box_id');
            [$wBox, $hBox] = $measurements['box_id'];

            $fontSize = $this->calculateFontSize($label['box_id'], $wBox, $hBox);
            $this->drawTextCell('Courier', '', $fontSize, $label['box_id'], $boxX, $boxY, $wName, $hName, 'L');
        }
        return $this->Pdf->getOutPDFString();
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
        $this->drawTextCell('Courier', '', 11.0, $date, 90.0, 62.0, 20.0, 3.0);
    }

    private function writeSchool(string $school): void
    {
        $this->drawTextCell('Courier', '', 16.0, $school, 106.0, 84.0, 60.0, 5.0);
    }

    private function writeNrOfBoxes(int $nrOfBoxes): void
    {
        $this->drawTextCell('Courier', '', 13.0, $nrOfBoxes . ' st', 61.0, 120.0, 10.0, 3.0);
    }

    private function writeBoxText(array $boxText): void
    {
        $this->writeMultiRowText($boxText, 28, 124);
    }

    private function writeBoxPrice(string $boxPrice): void
    {
        $this->drawTextCell('Courier', '', 13.0, $boxPrice . ' kr', 154.0, 123.0, 25.0, 3.0);
        $this->drawTextCell('Courier', '', 10.0, $boxPrice . ' kr', 142.0, 175.0, 20.0, 3.0);
    }

    private function writeNrOfSeminars(int $nrOfSeminars): void
    {
        $this->drawTextCell('Courier', '', 13.0, $nrOfSeminars . ' st', 79.0, 135.0, 10.0, 3.0);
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
        $this->drawTextCell('Courier', '', (float)$fontSize, $multiRowText[0], $xPos, $yPos, $width, $height);

        if (count($multiRowText) === 2) {
            $this->drawTextCell('Courier', '', (float)$fontSize, $multiRowText[1], $xPos, $yPos + $height, $width, $height);
        }
    }

    private function writeSeminarPrice(int $seminarPrice): void
    {
        $this->drawTextCell('Courier', '', 13.0, $seminarPrice . ' kr', 154.0, 137.0, 25.0, 3.0);
        $this->drawTextCell('Courier', '', 10.0, $seminarPrice . ' kr', 142.0, 179.0, 20.0, 3.0);
    }

    private function writeTotal(int $total): void
    {
        $this->drawTextCell('Courier', '', 13.0, (string)$total, 150.0, 154.5, 25.0, 3.0);
    }

    private function calculateFontSize(string $text, float $maxWidth, float $maxHeight): int
    {
        $length = mb_strlen($text);
        if($length === 0){
            return 10;   // default size to avoid division by zero
        }
        $this->ensureLetterMetrics();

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