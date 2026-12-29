<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;
use Wr\Core\Domain\NameNormalizer;
use XMLReader;
use ZipArchive;

/** Minimal xlsx reader and writer for yearly sheet imports and exports. */
final class Xlsx
{
    /**
     * @return array<string, list<array{row: int, cells: array<int, string>}>>
     */
    public static function read(string $path, ?string $only = null): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('unreadable');
        }

        try {
            $strings = self::sharedStrings($zip);
            $targets = self::sheetTargets($zip);
            $wanted = $only === null ? null : NameNormalizer::key($only);
            $sheets = [];

            foreach ($targets as $name => $target) {
                if ($wanted !== null && NameNormalizer::key($name) !== $wanted) {
                    continue;
                }

                $xml = $zip->getFromName($target);

                if ($xml === false) {
                    continue;
                }

                $sheets[$name] = self::rows($xml, $strings);
            }

            if ($only !== null && $sheets === [] && count($targets) === 1) {
                $name = array_key_first($targets);
                $xml = $zip->getFromName($targets[$name]);

                if ($xml !== false) {
                    $sheets[$name] = self::rows($xml, $strings);
                }
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array<string, iterable<int, list<mixed>>|array<string, mixed>>  $sheets
     */
    public static function write(string $path, array $sheets): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('unwritable');
        }

        $normalized = [];
        $drawings = [];
        $charts = [];
        $chartIndex = 0;
        $drawingIndex = 0;

        foreach ($sheets as $name => $sheet) {
            $book = self::normalize($sheet);
            $normalized[$name] = $book;

            if (($book['charts'] ?? []) === []) {
                continue;
            }

            $drawingIndex++;
            $sheetCharts = [];

            foreach ($book['charts'] as $chart) {
                $chartIndex++;
                $charts[$chartIndex] = self::chartXml($chart, (string) $name);
                $sheetCharts[] = $chartIndex;
            }

            $drawings[] = [
                'sheet' => count($normalized),
                'drawing' => $drawingIndex,
                'charts' => $sheetCharts,
                'anchors' => $book['charts'],
            ];
        }

        $names = array_keys($normalized);
        $zip->addFromString('[Content_Types].xml', self::contentTypes(count($names), count($drawings), count($charts)));
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook($names));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels(count($names)));
        $zip->addFromString('xl/styles.xml', self::styles());

        $index = 1;

        foreach ($normalized as $book) {
            $drawing = null;

            foreach ($drawings as $item) {
                if ($item['sheet'] === $index) {
                    $drawing = $item;
                    break;
                }
            }

            $zip->addFromString('xl/worksheets/sheet'.$index.'.xml', self::worksheet($book, $drawing !== null));

            if ($drawing !== null) {
                $zip->addFromString('xl/worksheets/_rels/sheet'.$index.'.xml.rels', self::sheetRels($drawing['drawing']));
                $zip->addFromString('xl/drawings/drawing'.$drawing['drawing'].'.xml', self::drawingXml($drawing['anchors']));
                $zip->addFromString('xl/drawings/_rels/drawing'.$drawing['drawing'].'.xml.rels', self::drawingRels($drawing['charts']));
            }

            $index++;
        }

        foreach ($charts as $id => $xml) {
            $zip->addFromString('xl/charts/chart'.$id.'.xml', $xml);
        }

        $zip->close();
    }

    /** @return array<string, string> */
    private static function sheetTargets(ZipArchive $zip): array
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbook === false || $rels === false) {
            throw new RuntimeException('unreadable');
        }

        $map = [];
        $relXml = simplexml_load_string($rels);

        if ($relXml === false) {
            throw new RuntimeException('unreadable');
        }

        foreach ($relXml->Relationship as $rel) {
            $target = (string) $rel['Target'];
            $target = ltrim(str_replace('\\', '/', $target), '/');
            $map[(string) $rel['Id']] = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
        }

        $book = simplexml_load_string($workbook);

        if ($book === false) {
            throw new RuntimeException('unreadable');
        }

        $sheets = [];

        foreach ($book->sheets->sheet as $sheet) {
            $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $name = trim((string) $sheet['name']);

            if ($name !== '' && isset($map[$id])) {
                $sheets[$name] = $map[$id];
            }
        }

        return $sheets;
    }

    /** @return list<string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if ($xml === false) {
            return [];
        }

        $doc = simplexml_load_string($xml);

        if ($doc === false) {
            return [];
        }

        $strings = [];

        foreach ($doc->si as $item) {
            $text = isset($item->t) ? (string) $item->t : '';

            foreach ($item->r as $run) {
                $text .= (string) $run->t;
            }

            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @param  list<string>  $strings
     * @return list<array{row: int, cells: array<int, string>}>
     */
    private static function rows(string $xml, array $strings): array
    {
        $reader = new XMLReader;
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        $rows = [];
        $row = 0;
        $cells = [];
        $inRow = false;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row') {
                $row = (int) $reader->getAttribute('r');
                $cells = [];
                $inRow = ! $reader->isEmptyElement;

                continue;
            }

            if ($inRow && $reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'c') {
                $ref = (string) $reader->getAttribute('r');
                $value = trim(self::readCell($reader, (string) $reader->getAttribute('t'), $strings));

                if ($ref !== '' && $value !== '') {
                    $cells[self::columnIndex($ref)] = $value;
                }

                continue;
            }

            if ($inRow && $reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'row') {
                if ($cells !== []) {
                    $rows[] = ['row' => $row > 0 ? $row : count($rows) + 1, 'cells' => $cells];
                }

                $inRow = false;
            }
        }

        $reader->close();

        return $rows;
    }

    /** @param  list<string>  $strings */
    private static function readCell(XMLReader $reader, string $type, array $strings): string
    {
        if ($reader->isEmptyElement) {
            return '';
        }

        $depth = $reader->depth;
        $raw = '';
        $inline = '';

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'c' && $reader->depth === $depth) {
                break;
            }

            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            if ($reader->localName === 'v') {
                $raw = $reader->readString();
            } elseif ($reader->localName === 't') {
                $inline .= $reader->readString();
            }
        }

        return match ($type) {
            's' => $strings[(int) $raw] ?? '',
            'inlineStr' => $inline,
            'b' => $raw === '1' ? '1' : '0',
            default => $raw,
        };
    }

    private static function columnIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/', strtoupper($ref), $match);
        $index = 0;

        foreach (str_split($match[1] ?? 'A') as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index;
    }

    private static function columnLetter(int $index): string
    {
        $letter = '';

        while ($index > 0) {
            $index--;
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26);
        }

        return $letter;
    }

    /**
     * @param  iterable<int, list<mixed>>|array<string, mixed>  $sheet
     * @return array<string, mixed>
     */
    private static function normalize(mixed $sheet): array
    {
        if (is_array($sheet) && array_key_exists('rows', $sheet)) {
            return $sheet + [
                'simple' => false,
                'widths' => [],
                'merges' => [],
                'charts' => [],
                'money' => [],
                'ints' => [],
                'freeze' => 0,
                'filter' => '',
                'tab' => '1F4B99',
            ];
        }

        $rows = [];

        foreach ($sheet as $index => $row) {
            $rows[] = [
                'type' => $index === 0 ? 'legacy-header' : 'legacy',
                'cells' => $row,
            ];
        }

        return [
            'simple' => true,
            'rows' => $rows,
            'widths' => [],
            'merges' => [],
            'charts' => [],
            'money' => [],
            'ints' => [],
            'freeze' => 0,
            'filter' => '',
            'tab' => '',
        ];
    }

    /** @param  array<string, mixed>  $book */
    private static function worksheet(array $book, bool $drawing): string
    {
        $simple = (bool) $book['simple'];
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            .($drawing ? ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"' : '')
            .'>';

        if (! $simple) {
            $xml .= '<sheetPr>';

            if (($book['tab'] ?? '') !== '') {
                $xml .= '<tabColor rgb="FF'.$book['tab'].'"/>';
            }

            $xml .= '<pageSetUpPr fitToPage="1"/></sheetPr>';
        }

        if (! $simple) {
            $xml .= self::sheetViews((int) ($book['freeze'] ?? 0));
            $xml .= '<sheetFormatPr defaultRowHeight="18"/>';
            $xml .= self::cols($book['widths'] ?? []);
        }

        $xml .= '<sheetData>';
        $number = 1;
        $dataIndex = 0;
        $maxCol = 1;

        foreach ($book['rows'] as $row) {
            $type = (string) ($row['type'] ?? 'legacy');
            $cells = $row['cells'] ?? [];
            $height = match ($type) {
                'title' => 24,
                'kpi' => 22,
                default => 18,
            };
            $xml .= $simple ? '<row r="'.$number.'">' : '<row r="'.$number.'" ht="'.$height.'" customHeight="1">';
            $column = 1;

            foreach ($cells as $value) {
                $ref = self::columnLetter($column).$number;
                $xml .= $simple
                    ? self::cellXml($ref, $value, $type === 'legacy-header')
                    : self::styledCell($ref, $value, $type, $column, $book, $dataIndex, $row);
                $maxCol = max($maxCol, $column);
                $column++;
            }

            $xml .= '</row>';

            if ($type === 'data') {
                $dataIndex++;
            }

            $number++;
        }

        $xml .= '</sheetData>';

        if (! $simple) {
            if (($book['filter'] ?? '') !== '') {
                $xml .= '<autoFilter ref="'.$book['filter'].'"/>';
            }

            $merges = $book['merges'] ?? [];

            if ($merges === [] && $maxCol > 1) {
                foreach ($book['rows'] as $offset => $row) {
                    if (($row['type'] ?? '') === 'title') {
                        $merges[] = 'A'.($offset + 1).':'.self::columnLetter($maxCol).($offset + 1);
                    }
                }
            }

            if ($merges !== []) {
                $xml .= '<mergeCells count="'.count($merges).'">';

                foreach ($merges as $merge) {
                    $xml .= '<mergeCell ref="'.$merge.'"/>';
                }

                $xml .= '</mergeCells>';
            }

            $xml .= '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.25" footer="0.25"/>'
                .'<pageSetup orientation="landscape" paperSize="1" fitToPage="1" fitToWidth="1" fitToHeight="0"/>'
                .'<headerFooter><oddFooter>&amp;C&amp;P / &amp;N</oddFooter></headerFooter>';
        }

        if ($drawing) {
            $xml .= '<drawing r:id="rId1"/>';
        }

        return $xml.'</worksheet>';
    }

    private static function sheetViews(int $freeze): string
    {
        if ($freeze < 1) {
            return '<sheetViews><sheetView workbookViewId="0"/></sheetViews>';
        }

        $top = $freeze + 1;

        return '<sheetViews><sheetView workbookViewId="0">'
            .'<pane ySplit="'.$freeze.'" topLeftCell="A'.$top.'" activePane="bottomLeft" state="frozen"/>'
            .'<selection pane="bottomLeft" activeCell="A'.$top.'" sqref="A'.$top.'"/>'
            .'</sheetView></sheetViews>';
    }

    /** @param  list<float|int>  $widths */
    private static function cols(array $widths): string
    {
        if ($widths === []) {
            return '';
        }

        $xml = '<cols>';

        foreach ($widths as $index => $width) {
            $column = $index + 1;
            $xml .= '<col min="'.$column.'" max="'.$column.'" width="'.$width.'" customWidth="1"/>';
        }

        return $xml.'</cols>';
    }

    /**
     * @param  array<string, mixed>  $book
     * @param  array<string, mixed>  $row
     */
    private static function styledCell(string $ref, mixed $value, string $type, int $column, array $book, int $dataIndex, array $row): string
    {
        $keepEmpty = in_array($type, ['header', 'kpi-label', 'data', 'filter', 'filter-label'], true);

        if ($type === 'blank' || (($value === null || $value === '') && ! $keepEmpty)) {
            return '';
        }

        $style = self::styleId($type, $column, $value, $book, $dataIndex, $row);

        if ($value === null || $value === '') {
            return '<c r="'.$ref.'" s="'.$style.'"/>';
        }

        if (is_int($value) || is_float($value)) {
            return '<c r="'.$ref.'" s="'.$style.'"><v>'.$value.'</v></c>';
        }

        $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<c r="'.$ref.'" t="inlineStr" s="'.$style.'"><is><t>'.$text.'</t></is></c>';
    }

    /**
     * @param  array<string, mixed>  $book
     * @param  array<string, mixed>  $row
     */
    private static function styleId(string $type, int $column, mixed $value, array $book, int $dataIndex, array $row): int
    {
        $zebra = $dataIndex % 2 === 1;
        $moneyCols = $row['money'] ?? $book['money'] ?? [];
        $intCols = $row['ints'] ?? $book['ints'] ?? [];
        $money = in_array($column, $moneyCols, true);
        $int = in_array($column, $intCols, true);
        $numeric = is_int($value) || is_float($value);

        return match ($type) {
            'title' => 3,
            'meta' => 4,
            'section' => 5,
            'header' => 6,
            'kpi-label' => 11,
            'kpi' => $numeric ? 12 : 11,
            'filter-label' => 15,
            'filter' => $column === 1 ? 15 : 7,
            'data' => $money && $numeric ? ($zebra ? 10 : 8) : ($int && $numeric ? ($zebra ? 14 : 13) : ($zebra ? 9 : 7)),
            default => 7,
        };
    }

    private static function cellXml(string $ref, mixed $value, bool $header): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            $style = $header ? ' s="1"' : (is_float($value) ? ' s="2"' : '');

            return '<c r="'.$ref.'"'.$style.'><v>'.$value.'</v></c>';
        }

        $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $style = $header ? ' s="1"' : '';

        return '<c r="'.$ref.'" t="inlineStr"'.$style.'><is><t>'.$text.'</t></is></c>';
    }

    private static function contentTypes(int $sheets, int $drawings, int $charts): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';

        for ($i = 1; $i <= $sheets; $i++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        for ($i = 1; $i <= $drawings; $i++) {
            $xml .= '<Override PartName="/xl/drawings/drawing'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
        }

        for ($i = 1; $i <= $charts; $i++) {
            $xml .= '<Override PartName="/xl/charts/chart'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
        }

        return $xml.'</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    /** @param  list<string>  $names */
    private static function workbook(array $names): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';

        foreach ($names as $index => $name) {
            $safe = htmlspecialchars(mb_substr($name, 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= '<sheet name="'.$safe.'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return $xml.'</sheets></workbook>';
    }

    private static function workbookRels(int $sheets): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

        for ($i = 1; $i <= $sheets; $i++) {
            $xml .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }

        $xml .= '<Relationship Id="rId'.($sheets + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return $xml.'</Relationships>';
    }

    private static function sheetRels(int $drawing): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing'.$drawing.'.xml"/>'
            .'</Relationships>';
    }

    /** @param  list<int>  $charts */
    private static function drawingRels(array $charts): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

        foreach ($charts as $index => $chart) {
            $xml .= '<Relationship Id="rId'.($index + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart" Target="../charts/chart'.$chart.'.xml"/>';
        }

        return $xml.'</Relationships>';
    }

    /** @param  list<array<string, mixed>>  $charts */
    private static function drawingXml(array $charts): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">';

        foreach ($charts as $index => $chart) {
            $fromCol = (int) ($chart['fromCol'] ?? 5);
            $fromRow = (int) ($chart['fromRow'] ?? 0);
            $toCol = (int) ($chart['toCol'] ?? 14);
            $toRow = (int) ($chart['toRow'] ?? 16);
            $id = $index + 1;
            $xml .= '<xdr:twoCellAnchor>'
                .'<xdr:from><xdr:col>'.$fromCol.'</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>'.$fromRow.'</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
                .'<xdr:to><xdr:col>'.$toCol.'</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>'.$toRow.'</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
                .'<xdr:graphicFrame macro="">'
                .'<xdr:nvGraphicFramePr><xdr:cNvPr id="'.$id.'" name="Chart '.$id.'"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
                .'<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="9144000" cy="4572000"/></xdr:xfrm>'
                .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart">'
                .'<c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:id="rId'.$id.'"/>'
                .'</a:graphicData></a:graphic></xdr:graphicFrame><xdr:clientData/></xdr:twoCellAnchor>';
        }

        return $xml.'</xdr:wsDr>';
    }

    /** @param  array<string, mixed>  $chart */
    private static function chartXml(array $chart, string $sheet): string
    {
        $title = htmlspecialchars((string) ($chart['title'] ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $type = (string) ($chart['type'] ?? 'col');
        $cats = self::formula((string) $sheet, (string) $chart['cats']);
        $series = '';

        foreach ($chart['series'] as $index => $item) {
            $name = self::formula((string) $sheet, (string) $item['name']);
            $values = self::formula((string) $sheet, (string) $item['values']);
            $color = htmlspecialchars((string) ($item['color'] ?? '1F4B99'), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $fill = $type === 'pie' ? '' : '<c:spPr><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill><a:ln><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill></a:ln></c:spPr>';
            $points = '';

            if ($type === 'pie') {
                foreach (['059669', 'D97706', '1F4B99', 'DC2626'] as $point => $slice) {
                    $points .= '<c:dPt><c:idx val="'.$point.'"/><c:bubble3D val="0"/><c:spPr><a:solidFill><a:srgbClr val="'.$slice.'"/></a:solidFill></c:spPr></c:dPt>';
                }
            }

            $series .= '<c:ser><c:idx val="'.$index.'"/><c:order val="'.$index.'"/>'
                .'<c:tx><c:strRef><c:f>'.$name.'</c:f></c:strRef></c:tx>'
                .$fill
                .$points
                .'<c:cat><c:strRef><c:f>'.$cats.'</c:f></c:strRef></c:cat>'
                .'<c:val><c:numRef><c:f>'.$values.'</c:f></c:numRef></c:val>'
                .'</c:ser>';
        }

        $plot = $type === 'pie'
            ? '<c:pieChart><c:varyColors val="1"/>'.$series.'<c:dLbls><c:showLegendKey val="0"/><c:showVal val="0"/><c:showCatName val="1"/><c:showSerName val="0"/><c:showPercent val="1"/></c:dLbls></c:pieChart>'
            : '<c:barChart><c:barDir val="'.($type === 'bar' ? 'bar' : 'col').'"/><c:grouping val="clustered"/><c:varyColors val="0"/>'.$series
                .'<c:axId val="1"/><c:axId val="2"/></c:barChart>'
                .'<c:catAx><c:axId val="1"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/><c:axPos val="'.($type === 'bar' ? 'l' : 'b').'"/><c:majorTickMark val="out"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/><c:crossAx val="2"/><c:crosses val="autoZero"/><c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/></c:catAx>'
                .'<c:valAx><c:axId val="2"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/><c:axPos val="'.($type === 'bar' ? 'b' : 'l').'"/><c:majorGridlines/><c:numFmt formatCode="$#,##0" sourceLinked="0"/><c:majorTickMark val="out"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/><c:crossAx val="1"/><c:crosses val="autoZero"/><c:crossBetween val="between"/></c:valAx>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<c:chart><c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="1200" b="1"/></a:pPr><a:r><a:rPr lang="es-CO" sz="1200" b="1"/><a:t>'.$title.'</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
            .'<c:autoTitleDeleted val="0"/><c:plotArea><c:layout/>'.$plot.'</c:plotArea>'
            .'<c:legend><c:legendPos val="b"/><c:overlay val="0"/></c:legend><c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart>'
            .'</c:chartSpace>';
    }

    private static function formula(string $sheet, string $ref): string
    {
        $name = mb_substr($sheet, 0, 31);
        $quoted = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1 ? $name : "'".str_replace("'", "''", $name)."'";

        return htmlspecialchars($quoted.'!'.$ref, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="2"><numFmt numFmtId="164" formatCode="$#,##0.00"/><numFmt numFmtId="165" formatCode="#,##0"/></numFmts>'
            .'<fonts count="6">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><sz val="10"/><color rgb="FF6B7280"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="14"/><color rgb="FF1F4B99"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="7">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF1F4B99"/><bgColor rgb="FF1F4B99"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE8EEF8"/><bgColor rgb="FFE8EEF8"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor rgb="FFF8FAFC"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF3F4F6"/><bgColor rgb="FFF3F4F6"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF173A78"/><bgColor rgb="FF173A78"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="3">'
            .'<border/>'
            .'<border><left style="thin"><color rgb="FFE5E7EB"/></left><right style="thin"><color rgb="FFE5E7EB"/></right><top style="thin"><color rgb="FFE5E7EB"/></top><bottom style="thin"><color rgb="FFE5E7EB"/></bottom></border>'
            .'<border><left style="thin"><color rgb="FF1F4B99"/></left><right style="thin"><color rgb="FF1F4B99"/></right><top style="thin"><color rgb="FF1F4B99"/></top><bottom style="thin"><color rgb="FF1F4B99"/></bottom></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="16">'
            .'<xf/>'
            .'<xf fontId="1" applyFont="1"/>'
            .'<xf numFmtId="2" applyNumberFormat="1"/>'
            .'<xf fontId="2" fillId="2" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf fontId="3" applyFont="1"/>'
            .'<xf fontId="1" fillId="3" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf fontId="4" fillId="2" borderId="2" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf borderId="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="164" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf fillId="4" borderId="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="164" fillId="4" borderId="1" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf fontId="1" fillId="5" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'<xf fontId="5" numFmtId="164" fillId="3" applyFont="1" applyNumberFormat="1" applyFill="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="165" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="165" fillId="4" borderId="1" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf fontId="1" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
