<?php

final class Xlsx
{
    public static function createDeskLayoutFile(array $desks, int $baseCols = 30, int $baseRows = 30, array $groups = []): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('ZipArchive uzantisi bulunamadi.');
        }

        $defaultDeskColor = 'B07D45';
        $headerFill = '2B2B2B';
        $maxCol = max(1, $baseCols);
        $maxRow = max(1, $baseRows);

        $colors = [];
        $colors[$defaultDeskColor] = true;
        foreach ($desks as $desk) {
            if (!is_array($desk)) {
                continue;
            }
            $startX = isset($desk['grid_x']) ? (int) $desk['grid_x'] : 1;
            $startY = isset($desk['grid_y']) ? (int) $desk['grid_y'] : 1;
            $width = isset($desk['width']) ? (int) $desk['width'] : 1;
            $height = isset($desk['height']) ? (int) $desk['height'] : 1;

            $startX = max(1, $startX);
            $startY = max(1, $startY);
            $width = max(1, $width);
            $height = max(1, $height);

            $endX = $startX + $width - 1;
            $endY = $startY + $height - 1;
            $maxCol = max($maxCol, $endX);
            $maxRow = max($maxRow, $endY);

            $hex = self::normalizeHexColor($desk['color_hex'] ?? null, $defaultDeskColor);
            $colors[$hex] = true;
        }

        foreach ($groups as $group) {
            if (!is_array($group)) {
                continue;
            }
            $hex = self::normalizeHexColor($group['color_hex'] ?? null, $defaultDeskColor);
            $colors[$hex] = true;
        }

        $colorList = array_keys($colors);
        sort($colorList);

        $fillIdByColor = [];
        $styleIdByColor = [];
        foreach ($colorList as $index => $hex) {
            $fillIdByColor[$hex] = 2 + $index;
            $styleIdByColor[$hex] = 1 + $index;
        }

        $styleIdHeaderTitle = 1 + count($colorList);
        $styleIdHeaderMeta = 2 + count($colorList);
        $styleIdHeaderLabel = 3 + count($colorList);

        $generatedAt = date('d.m.Y H:i');
        $sheetXml = self::buildSheetXml(
            $desks,
            $groups,
            $styleIdByColor,
            $defaultDeskColor,
            $maxCol,
            $maxRow,
            $styleIdHeaderTitle,
            $styleIdHeaderMeta,
            $styleIdHeaderLabel,
            $generatedAt
        );
        $stylesXml = self::buildStylesXml($colorList, $fillIdByColor, $headerFill);
        $workbookXml = self::buildWorkbookXml();
        $workbookRelsXml = self::buildWorkbookRelsXml();
        $relsXml = self::buildRootRelsXml();
        $contentTypesXml = self::buildContentTypesXml();
        $themeXml = self::buildThemeXml();
        [$coreXml, $appXml] = self::buildDocPropsXml();

        $tmpPath = tempnam(sys_get_temp_dir(), 'deskmap_xlsx_');
        if ($tmpPath === false) {
            throw new RuntimeException('Gecici dosya olusturulamadi.');
        }

        $zipPath = $tmpPath . '.xlsx';
        @unlink($zipPath);
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
            @unlink($tmpPath);
            throw new RuntimeException('XLSX dosyasi olusturulamadi.');
        }

        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $relsXml);
        $zip->addFromString('docProps/core.xml', $coreXml);
        $zip->addFromString('docProps/app.xml', $appXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/theme/theme1.xml', $themeXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        @unlink($tmpPath);

        return $zipPath;
    }

    private static function normalizeHexColor($value, string $fallbackRrgB): string
    {
        $fallback = strtoupper($fallbackRrgB);
        if (!is_string($value)) {
            return $fallback;
        }
        $value = trim($value);
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return strtoupper(substr($value, 1));
        }
        if (preg_match('/^[0-9a-fA-F]{6}$/', $value)) {
            return strtoupper($value);
        }
        return $fallback;
    }

    private static function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function columnLetter(int $col): string
    {
        $col = max(1, $col);
        $letter = '';
        while ($col > 0) {
            $mod = ($col - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $col = (int) (($col - $mod - 1) / 26);
        }
        return $letter;
    }

    private static function buildSheetXml(
        array $desks,
        array $groups,
        array $styleIdByColor,
        string $defaultDeskColor,
        int $maxCol,
        int $maxRow,
        int $styleIdHeaderTitle,
        int $styleIdHeaderMeta,
        int $styleIdHeaderLabel,
        string $generatedAt
    ): string {
        $maxCol = max(1, $maxCol);
        $maxRow = max(1, $maxRow);

        $cellsByRow = [];
        $merges = [];

        $title = 'Masa Yerlesim Plani';
        $meta = 'Olusturma: ' . $generatedAt;

        $metaBlockCols = min(10, max(6, (int) round($maxCol * 0.25)));
        if ($maxCol <= 10) {
            $metaBlockCols = min(4, $maxCol);
        }

        $titleEndCol = max(1, $maxCol - $metaBlockCols);
        $metaStartCol = $titleEndCol + 1;
        if ($metaStartCol > $maxCol) {
            $metaStartCol = null;
        }

        $cellsByRow[1][1] = [
            'r' => 'A1',
            's' => $styleIdHeaderTitle,
            'v' => $title,
        ];

        $legendStartRow = 2;
        if ($metaStartCol === null) {
            if ($maxCol > 1) {
                $merges[] = 'A1:' . self::columnLetter($maxCol) . '1';
            }
            $cellsByRow[2][1] = [
                'r' => 'A2',
                's' => $styleIdHeaderMeta,
                'v' => $meta,
            ];
            if ($maxCol > 1) {
                $merges[] = 'A2:' . self::columnLetter($maxCol) . '2';
            }
            $legendStartRow = 3;
        } else {
            if ($titleEndCol > 1) {
                $merges[] = 'A1:' . self::columnLetter($titleEndCol) . '1';
            }
            $metaCellRef = self::columnLetter($metaStartCol) . '1';
            $cellsByRow[1][$metaStartCol] = [
                'r' => $metaCellRef,
                's' => $styleIdHeaderMeta,
                'v' => $meta,
            ];
            if ($metaStartCol < $maxCol) {
                $merges[] = self::columnLetter($metaStartCol) . '1:' . self::columnLetter($maxCol) . '1';
            }
        }

        $lastLegendRow = $legendStartRow - 1;
        if (!empty($groups)) {
            $labelCols = min(2, $maxCol);
            $legendRow = $legendStartRow;
            $legendCol = 1 + $labelCols;
            $blockCols = 3;

            $cellsByRow[$legendStartRow][1] = [
                'r' => 'A' . $legendStartRow,
                's' => $styleIdHeaderLabel,
                'v' => 'Gruplar',
            ];
            if ($labelCols > 1) {
                $merges[] = 'A' . $legendStartRow . ':' . self::columnLetter($labelCols) . $legendStartRow;
            }

            foreach ($groups as $group) {
                if (!is_array($group)) {
                    continue;
                }

                $groupName = isset($group['name']) ? trim((string) $group['name']) : '';
                if ($groupName === '') {
                    continue;
                }

                $hex = self::normalizeHexColor($group['color_hex'] ?? null, $defaultDeskColor);
                $styleId = $styleIdByColor[$hex] ?? 0;

                if ($legendCol + $blockCols - 1 > $maxCol) {
                    $legendRow++;
                    $legendCol = 1;
                }

                $endCol = min($maxCol, $legendCol + $blockCols - 1);
                $cellRef = self::columnLetter($legendCol) . $legendRow;
                $cellsByRow[$legendRow][$legendCol] = [
                    'r' => $cellRef,
                    's' => $styleId,
                    'v' => $groupName,
                ];

                if ($endCol > $legendCol) {
                    $merges[] = self::columnLetter($legendCol) . $legendRow . ':' . self::columnLetter($endCol) . $legendRow;
                }

                $legendCol = $endCol + 1;
            }

            $lastLegendRow = $legendRow;
        }

        $gridTopRow = max(3, $lastLegendRow + 2);

        foreach ($desks as $desk) {
            if (!is_array($desk)) {
                continue;
            }

            $name = isset($desk['name']) ? (string) $desk['name'] : '';
            $startX = isset($desk['grid_x']) ? (int) $desk['grid_x'] : 1;
            $startY = isset($desk['grid_y']) ? (int) $desk['grid_y'] : 1;
            $width = isset($desk['width']) ? (int) $desk['width'] : 1;
            $height = isset($desk['height']) ? (int) $desk['height'] : 1;

            $startX = max(1, $startX);
            $startY = max(1, $startY);
            $width = max(1, $width);
            $height = max(1, $height);

            $endX = $startX + $width - 1;
            $endY = $startY + $height - 1;

            $startYExcel = $gridTopRow + $startY - 1;
            $endYExcel = $gridTopRow + $endY - 1;

            $hex = self::normalizeHexColor($desk['color_hex'] ?? null, $defaultDeskColor);
            $styleId = $styleIdByColor[$hex] ?? 0;

            $cellRef = self::columnLetter($startX) . $startYExcel;
            $cellsByRow[$startYExcel][$startX] = [
                'r' => $cellRef,
                's' => $styleId,
                'v' => $name
            ];

            if ($width > 1 || $height > 1) {
                $merges[] = self::columnLetter($startX) . $startYExcel . ':' . self::columnLetter($endX) . $endYExcel;
            }
        }

        ksort($cellsByRow);
        foreach ($cellsByRow as &$rowCells) {
            ksort($rowCells);
        }
        unset($rowCells);

        $sheetMaxRow = ($gridTopRow - 1) + $maxRow;
        $dimensionRef = 'A1:' . self::columnLetter($maxCol) . $sheetMaxRow;

        $rowsXml = '';
        foreach ($cellsByRow as $rowNum => $rowCells) {
            $rowNum = (int) $rowNum;
            $cellsXml = '';
            foreach ($rowCells as $cell) {
                $value = self::escapeXml((string) ($cell['v'] ?? ''));
                $style = (int) ($cell['s'] ?? 0);
                $ref = self::escapeXml((string) ($cell['r'] ?? ''));

                $cellsXml .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t>' . $value . '</t></is></c>';
            }

            $rowAttrs = '';
            if ($rowNum === 1) {
                $rowAttrs = ' ht="28" customHeight="1"';
            } elseif ($rowNum < $gridTopRow) {
                $rowAttrs = ' ht="22" customHeight="1"';
            }

            $rowsXml .= '<row r="' . $rowNum . '"' . $rowAttrs . '>' . $cellsXml . '</row>';
        }

        // Larger cells for readability (desk blocks appear bigger in Excel).
        $colsXml = '<cols><col min="1" max="' . (int) $maxCol . '" width="10.5" customWidth="1"/></cols>';

        $mergeXml = '';
        if ($merges) {
            $mergeXml .= '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $ref) {
                $mergeXml .= '<mergeCell ref="' . self::escapeXml($ref) . '"/>';
            }
            $mergeXml .= '</mergeCells>';
        }

        $sheetViewXml = '<sheetViews><sheetView workbookViewId="0">';
        if ($gridTopRow > 1) {
            $sheetViewXml .= '<pane ySplit="' . (int) ($gridTopRow - 1) . '" topLeftCell="A' . (int) $gridTopRow . '" activePane="bottomLeft" state="frozen"/>';
            $sheetViewXml .= '<selection pane="bottomLeft" activeCell="A' . (int) $gridTopRow . '" sqref="A' . (int) $gridTopRow . '"/>';
        }
        $sheetViewXml .= '</sheetView></sheetViews>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<dimension ref="' . $dimensionRef . '"/>'
            . $sheetViewXml
            . '<sheetFormatPr defaultRowHeight="45" customHeight="1"/>'
            . $colsXml
            . '<sheetData>'
            . $rowsXml
            . '</sheetData>'
            . $mergeXml
            . '<printOptions horizontalCentered="1" verticalCentered="1" gridLines="1"/>'
            . '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="8" orientation="landscape" fitToWidth="1" fitToHeight="1"/>'
            . '</worksheet>';
    }

    private static function buildStylesXml(array $colors, array $fillIdByColor, string $headerFill): string
    {
        $headerFill = strtoupper(ltrim($headerFill, '#'));
        if (!preg_match('/^[0-9A-F]{6}$/', $headerFill)) {
            $headerFill = '2B2B2B';
        }

        $fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';
        foreach ($colors as $hex) {
            $hex = strtoupper($hex);
            $fills .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $hex . '"/><bgColor indexed="64"/></patternFill></fill>';
        }
        $fills .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $headerFill . '"/><bgColor indexed="64"/></patternFill></fill>';

        $headerFillId = 2 + count($colors);

        $cellXfs = '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>';
        foreach ($colors as $hex) {
            $fillId = $fillIdByColor[$hex] ?? 0;
            $cellXfs .= '<xf numFmtId="0" fontId="1" fillId="' . (int) $fillId . '" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
                . '<alignment horizontal="center" vertical="center" wrapText="1"/>'
                . '</xf>';
        }

        $cellXfs .= '<xf numFmtId="0" fontId="2" fillId="' . (int) $headerFillId . '" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            . '<alignment horizontal="center" vertical="center"/>'
            . '</xf>';
        $cellXfs .= '<xf numFmtId="0" fontId="3" fillId="' . (int) $headerFillId . '" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            . '<alignment horizontal="right" vertical="center"/>'
            . '</xf>';
        $cellXfs .= '<xf numFmtId="0" fontId="3" fillId="' . (int) $headerFillId . '" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            . '<alignment horizontal="left" vertical="center"/>'
            . '</xf>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="12"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="12"/><color rgb="FF000000"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="' . (3 + count($colors)) . '">' . $fills . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FF000000"/></left>'
            . '<right style="thin"><color rgb="FF000000"/></right>'
            . '<top style="thin"><color rgb="FF000000"/></top>'
            . '<bottom style="thin"><color rgb="FF000000"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . (4 + count($colors)) . '">' . $cellXfs . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function buildWorkbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Masa Plani" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml"/>'
            . '</Relationships>';
    }

    private static function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private static function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
    }

    private static function buildDocPropsXml(): array
    {
        $now = gmdate('Y-m-d\\TH:i:s\\Z');

        $core = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
            . ' xmlns:dcterms="http://purl.org/dc/terms/"'
            . ' xmlns:dcmitype="http://purl.org/dc/dcmitype/"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>DESKMAP Masa Plani</dc:title>'
            . '<dc:creator>DESKMAP</dc:creator>'
            . '<cp:lastModifiedBy>DESKMAP</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';

        $app = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"'
            . ' xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>DESKMAP</Application>'
            . '<DocSecurity>0</DocSecurity>'
            . '<ScaleCrop>false</ScaleCrop>'
            . '<Company></Company>'
            . '<LinksUpToDate>false</LinksUpToDate>'
            . '<SharedDoc>false</SharedDoc>'
            . '<HyperlinksChanged>false</HyperlinksChanged>'
            . '<AppVersion>1.0</AppVersion>'
            . '</Properties>';

        return [$core, $app];
    }

    private static function buildThemeXml(): string
    {
        // Standard Office theme (trimmed but valid).
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Office Theme">'
            . '<a:themeElements>'
            . '<a:clrScheme name="Office">'
            . '<a:dk1><a:sysClr val="windowText" lastClr="000000"/></a:dk1>'
            . '<a:lt1><a:sysClr val="window" lastClr="FFFFFF"/></a:lt1>'
            . '<a:dk2><a:srgbClr val="1F497D"/></a:dk2>'
            . '<a:lt2><a:srgbClr val="EEECE1"/></a:lt2>'
            . '<a:accent1><a:srgbClr val="4F81BD"/></a:accent1>'
            . '<a:accent2><a:srgbClr val="C0504D"/></a:accent2>'
            . '<a:accent3><a:srgbClr val="9BBB59"/></a:accent3>'
            . '<a:accent4><a:srgbClr val="8064A2"/></a:accent4>'
            . '<a:accent5><a:srgbClr val="4BACC6"/></a:accent5>'
            . '<a:accent6><a:srgbClr val="F79646"/></a:accent6>'
            . '<a:hlink><a:srgbClr val="0000FF"/></a:hlink>'
            . '<a:folHlink><a:srgbClr val="800080"/></a:folHlink>'
            . '</a:clrScheme>'
            . '<a:fontScheme name="Office">'
            . '<a:majorFont><a:latin typeface="Calibri"/></a:majorFont>'
            . '<a:minorFont><a:latin typeface="Calibri"/></a:minorFont>'
            . '</a:fontScheme>'
            . '<a:fmtScheme name="Office">'
            . '<a:fillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:fillStyleLst>'
            . '<a:lnStyleLst><a:ln w="6350"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:ln></a:lnStyleLst>'
            . '<a:effectStyleLst><a:effectStyle><a:effectLst/></a:effectStyle></a:effectStyleLst>'
            . '<a:bgFillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:bgFillStyleLst>'
            . '</a:fmtScheme>'
            . '</a:themeElements>'
            . '</a:theme>';
    }
}
