<?php

namespace App\Services;

use App\Models\Ppmp;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Collection;
use RuntimeException;
use ZipArchive;

class AppMphilgepsExcelExporter
{
    public const TEMPLATE_RELATIVE_PATH = 'resources/templates/app_mphilgeps_template.xlsx';

    /**
     * Official Mode of Procurement options from data_validation sheet.
     */
    protected const OFFICIAL_MODES = [
        'Competitive Bidding (Public Bidding)',
        'Competitive Dialogue',
        'Direct Acquisition',
        'Direct Contracting ',
        'Direct Procurement for Science, Technology and Innovation',
        'Direct Retail Purchase of POL and Airline Tickets',
        'Direct Sales',
        'International Competitive Bidding - Others',
        'Limited Source Bidding',
        'National Competitive Bidding - Others',
        'Negotiated Procurement  - Adjacent / Contiguous',
        'Negotiated Procurement  - Take-over of Contracts ',
        'Negotiated Procurement - Agency to Agency',
        'Negotiated Procurement - Community Participation',
        'Negotiated Procurement - Defense Cooperation Agreement',
        'Negotiated Procurement - Emergency Cases ',
        'Negotiated Procurement - Highly Technical Consultants ',
        'Negotiated Procurement - Lease of Real Property and Venue',
        'Negotiated Procurement - NGO Participation',
        'Negotiated Procurement - Sagip Saka',
        'Negotiated Procurement - Two Failed Biddings',
        'Negotiated Procurement - United Nations Agencies ',
        'Negotiated Procurement for International Events, Conferences, Summits, or Activities Hosted by the Philippine Government',
        'NP - Scientific, Scholarly/Artistic Work, Exclusive Tech. & Media Service',
        'Renewal of Contract per Appendix 21 (WETI)',
        'Renewal of Regular and Recurring Sevices per Appendix 37',
        'Repeat Order ',
        'Shopping - Ordinary/Regular Office Supplies & Equipment',
        'Small Value Procurement',
        'Unsolicited Offer with Bid Matching',
    ];

    /**
     * Build a temporary .xlsx file cloned byte-for-byte from the official mPhilGEPS APP template,
     * populating APP rows starting at Row 5 while preserving all 5 sheets, styles, borders,
     * merged cells, conditional formatting, dropdowns, and PMR columns.
     *
     * @param Collection<int, Ppmp> $ppmps
     * @return array{path: string, row_count: int, ppmp_count: int}
     */
    public function export(Collection $ppmps, ?string $fiscalYear = null, ?string $planType = null): array
    {
        $templatePath = base_path(self::TEMPLATE_RELATIVE_PATH);
        if (!is_file($templatePath)) {
            throw new RuntimeException('Official mPhilGEPS APP Excel template file is missing.');
        }

        $objectCodeLookup = $this->loadObjectCodeLookupFromTemplate($templatePath);
        $rows = $this->extractAppRows($ppmps, $objectCodeLookup);

        $tempDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'pmo_app_exports';
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0750, true);
        }

        $tempPath = $tempDir . DIRECTORY_SEPARATOR . 'app_mphilgeps_' . bin2hex(random_bytes(12)) . '.xlsx';
        if (!copy($templatePath, $tempPath)) {
            throw new RuntimeException('Unable to prepare temporary Excel export file.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tempPath) !== true) {
            @unlink($tempPath);
            throw new RuntimeException('Unable to open Excel template archive.');
        }

        try {
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml === false) {
                throw new RuntimeException('Template worksheet sheet1.xml not found.');
            }

            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->preserveWhiteSpace = true;
            $dom->formatOutput = false;

            $prevErrors = libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($sheetXml);
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);

            if (!$loaded) {
                throw new RuntimeException('Failed to parse template worksheet XML.');
            }

            $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('s', $ns);

            // 1. Update C1 title with Fiscal Year (preserving exact wording & style)
            $titleYear = $fiscalYear ? trim($fiscalYear) : '(Year)';
            $titleText = "Province of Davao Del Sur Annual Procurement Plan for FY {$titleYear}";
            if ($planType && in_array(strtoupper($planType), ['INDICATIVE', 'FINAL', 'SUPPLEMENTAL', 'AMENDED'], true)) {
                $titleText = "Province of Davao Del Sur " . ucfirst(strtolower($planType)) . " Annual Procurement Plan for FY {$titleYear}";
            }
            $c1Node = $xpath->query('//s:sheetData/s:row[@r="1"]/s:c[@r="C1"]')->item(0);
            if ($c1Node instanceof DOMElement) {
                $this->setInlineStringCell($dom, $c1Node, $ns, $titleText, false);
            }

            // 2. Index existing rows in sheetData
            $sheetDataNode = $xpath->query('//s:sheetData')->item(0);
            if (!$sheetDataNode instanceof DOMElement) {
                throw new RuntimeException('sheetData node not found in template.');
            }

            /** @var array<int, DOMElement> $rowMap */
            $rowMap = [];
            foreach ($xpath->query('./s:row', $sheetDataNode) as $rowEl) {
                if ($rowEl instanceof DOMElement) {
                    $rNum = (int) $rowEl->getAttribute('r');
                    if ($rNum >= 5) {
                        $rowMap[$rNum] = $rowEl;
                    }
                }
            }

            // 3. Clear sample Row 5 values in A..N and widen K, L, M columns to prevent ### overflow
            if (isset($rowMap[5])) {
                $this->clearAppColumnsInRow($rowMap[5], $xpath, 5);
            }

            foreach ($xpath->query('//s:cols/s:col') as $colEl) {
                if ($colEl instanceof DOMElement) {
                    $min = (int) $colEl->getAttribute('min');
                    $max = (int) $colEl->getAttribute('max');
                    if ($min >= 11 && $max <= 13) {
                        $colEl->setAttribute('width', '18.5');
                    }
                }
            }

            // Remove the template's "cell == 0 -> orange" conditional formatting rule on K/L
            // so valid 0.00 values in unused MOOE (L) or CO (M) columns never highlight orange in Excel.
            foreach ($xpath->query('//s:conditionalFormatting') as $cfEl) {
                if (!$cfEl instanceof DOMElement) {
                    continue;
                }
                $zeroRules = $xpath->query('./s:cfRule[@type="cellIs" and @operator="equal" and s:formula="0"]', $cfEl);
                if ($zeroRules && $zeroRules->length > 0 && $cfEl->parentNode) {
                    $cfEl->parentNode->removeChild($cfEl);
                }
            }

            // Clean white data-row styles from Row 8 of the official template (no hardcoded orange fill!)
            $styleMap = [
                'A' => '67',
                'B' => '66',
                'C' => '16',
                'D' => '68',
                'E' => '53',
                'F' => '54',
                'G' => '54',
                'H' => '54',
                'I' => '54',
                'J' => '55',
                'K' => '71',
                'L' => '71',
                'M' => '71',
                'N' => '70',
            ];

            // 4. Write APP rows starting at Row 5 (ALL columns A..N populated, zero blank cells)
            $currentRowNum = 5;
            foreach ($rows as $rowData) {
                if (isset($rowMap[$currentRowNum])) {
                    $rowEl = $rowMap[$currentRowNum];
                } else {
                    $rowEl = $dom->createElementNS($ns, 'row');
                    $rowEl->setAttribute('r', (string) $currentRowNum);
                    $rowEl->setAttribute('ht', '84');
                    $rowEl->setAttribute('customHeight', '1');
                    $sheetDataNode->appendChild($rowEl);
                    $rowMap[$currentRowNum] = $rowEl;
                }

                // Set clean readable row height for populated rows
                $rowEl->setAttribute('ht', '84');
                $rowEl->setAttribute('customHeight', '1');

                $this->writeCell($dom, $xpath, $rowEl, $ns, 'A', $currentRowNum, $styleMap['A'], 'str', $rowData['pap_code']);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'B', $currentRowNum, $styleMap['B'], 'str', $rowData['program_project']);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'C', $currentRowNum, $styleMap['C'], 'str', $rowData['object_code']);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'D', $currentRowNum, $styleMap['D'], 'str', $rowData['end_user']);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'E', $currentRowNum, $styleMap['E'], 'str', $rowData['mode_of_procurement']);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'F', $currentRowNum, $styleMap['F'], 'str', $rowData['sched_ads']);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'G', $currentRowNum, $styleMap['G'], 'str', $rowData['sched_bids']);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'H', $currentRowNum, $styleMap['H'], 'str', $rowData['sched_noa']);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'I', $currentRowNum, $styleMap['I'], 'str', $rowData['sched_contract']);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'J', $currentRowNum, $styleMap['J'], 'str', $rowData['source_of_funds']);

                // K = Total formula =SUM(L{r}:M{r}) with cached numeric value; always populate both L (MOOE) and M (CO) so no cell is blank/orange
                $mooe = round((float) $rowData['mooe'], 2);
                $co = round((float) $rowData['co'], 2);
                $total = round($mooe + $co, 2);

                $this->writeFormulaCell($dom, $xpath, $rowEl, $ns, 'K', $currentRowNum, $styleMap['K'], "SUM(L{$currentRowNum}:M{$currentRowNum})", $total);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'L', $currentRowNum, $styleMap['L'], 'num', $mooe);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'M', $currentRowNum, $styleMap['M'], 'num', $co);
                $this->writeCell($dom, $xpath, $rowEl, $ns, 'N', $currentRowNum, $styleMap['N'], 'str', $rowData['remarks']);

                $currentRowNum++;
            }

            $updatedXml = $dom->saveXML();
            if ($updatedXml === false) {
                throw new RuntimeException('Failed to serialize updated worksheet XML.');
            }

            $zip->addFromString('xl/worksheets/sheet1.xml', $updatedXml);

            // Force Excel to recalculate formulas cleanly on open if calcChain existed
            if ($zip->locateName('xl/calcChain.xml') !== false) {
                $zip->deleteName('xl/calcChain.xml');
            }

            $zip->close();
        } catch (\Throwable $e) {
            $zip->close();
            @unlink($tempPath);
            throw $e;
        }

        return [
            'path' => $tempPath,
            'row_count' => count($rows),
            'ppmp_count' => $ppmps->count(),
        ];
    }

    /**
     * Extract normalized APP rows from PPMPs using their generated app_data (falling back to items if needed).
     *
     * @param Collection<int, Ppmp> $ppmps
     * @param array<string, string> $objectCodeLookup
     * @return array<int, array<string, mixed>>
     */
    public function extractAppRows(Collection $ppmps, array $objectCodeLookup = []): array
    {
        $result = [];

        foreach ($ppmps as $ppmp) {
            $appData = is_array($ppmp->app_data) ? $ppmp->app_data : [];
            $savedRows = (isset($appData['rows']) && is_array($appData['rows']) && count($appData['rows']) > 0)
                ? $appData['rows']
                : null;

            $nonHeaderItems = $ppmp->items ? $ppmp->items->where('is_header', false)->values() : collect();
            $fy = trim((string) ($ppmp->fiscal_year ?: now()->format('Y')));

            $officeName = trim((string) ($ppmp->implementing_unit ?: ($ppmp->office?->name ?? '')));
            $programName = trim((string) ($ppmp->program_name ?? ''));
            $defaultEndUser = ($officeName && $programName)
                ? "{$officeName} - {$programName}"
                : ($officeName ?: ($programName ?: 'Implementing Unit'));

            $accountCodeRecord = $ppmp->accountCode;
            $rawAccountCode = trim((string) ($accountCodeRecord?->code ?: $ppmp->account_code ?: ''));
            $rawAccountName = trim((string) ($accountCodeRecord?->name ?? ''));
            $papCode = $this->formatPapCode($rawAccountCode, $rawAccountName) ?: ($ppmp->tracking_number ?: 'N/A');
            $isCapitalOutlay = $this->isCapitalOutlayCode($rawAccountCode, '', $ppmp->project_type);
            $objectCode = $this->deriveUacsObjectCode($rawAccountCode, $rawAccountName, $isCapitalOutlay, $objectCodeLookup);
            $isCapitalOutlay = $this->isCapitalOutlayCode($rawAccountCode, $objectCode, $ppmp->project_type);
            $trackerNo = trim((string) ($ppmp->tracking_number ?: $ppmp->ppmp_number ?: ''));

            if ($savedRows !== null) {
                foreach ($savedRows as $idx => $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    $matchingItem = $nonHeaderItems->firstWhere('id', $row['id'] ?? null) ?: ($nonHeaderItems[$idx] ?? null);
                    $projectTitle = trim((string) ($row['projectTitle'] ?? $matchingItem?->description ?? $ppmp->title ?? ''));
                    $cleanTitle = $this->stripLeadingAccountCode($projectTitle, $rawAccountCode, $rawAccountName);

                    $endUser = trim((string) ($row['endUser'] ?? '')) ?: $defaultEndUser;
                    $mode = $this->mapModeOfProcurement((string) ($row['modeOfProcurement'] ?? $matchingItem?->procurement_mode ?? 'Public Bidding'));
                    $startDate = trim((string) ($row['startDate'] ?? $matchingItem?->start_date ?? '')) ?: "Q1 {$fy}";
                    $endDate = trim((string) ($row['endDate'] ?? $matchingItem?->end_date ?? '')) ?: "Q2 {$fy}";
                    $sourceOfFunds = $this->mapSourceOfFunds((string) ($row['sourceOfFund'] ?? $matchingItem?->source_of_fund ?? $ppmp->source_of_fund ?? 'General Fund'));

                    $budget = (float) ($row['estimatedBudget'] ?? 0);
                    if ($budget <= 0 && $matchingItem && (float) ($matchingItem->estimated_budget ?? 0) > 0) {
                        $budget = (float) $matchingItem->estimated_budget;
                    }
                    if ($budget <= 0 && count($savedRows) === 1 && (float) ($ppmp->total_budget ?? 0) > 0) {
                        $budget = (float) $ppmp->total_budget;
                    }

                    $remarks = $this->formatRemarks((string) ($row['procurementStrategy'] ?? ''), $trackerNo);
                    $rowIsCo = $isCapitalOutlay || stripos((string) ($row['generalDescription'] ?? $matchingItem?->project_type ?? ''), 'infra') !== false;

                    $result[] = [
                        'pap_code' => $papCode,
                        'program_project' => $cleanTitle ?: ($ppmp->title ?? 'Untitled Procurement Project'),
                        'object_code' => $objectCode,
                        'end_user' => $endUser,
                        'mode_of_procurement' => $mode,
                        'sched_ads' => $startDate,
                        'sched_bids' => $startDate,
                        'sched_noa' => $endDate,
                        'sched_contract' => $endDate,
                        'source_of_funds' => $sourceOfFunds,
                        'mooe' => $rowIsCo ? 0.0 : $budget,
                        'co' => $rowIsCo ? $budget : 0.0,
                        'remarks' => $remarks,
                    ];
                }
            } else {
                if ($nonHeaderItems->count() > 0) {
                    foreach ($nonHeaderItems as $item) {
                        $budget = (float) ($item->estimated_budget ?? 0);
                        $rowIsCo = $isCapitalOutlay || stripos((string) ($item->project_type ?? ''), 'infra') !== false;
                        $startDate = trim((string) ($item->start_date ?? '')) ?: "Q1 {$fy}";
                        $endDate = trim((string) ($item->end_date ?? '')) ?: "Q2 {$fy}";
                        $remarks = $this->formatRemarks((string) ($item->remarks ?? ''), $trackerNo);

                        $result[] = [
                            'pap_code' => $papCode,
                            'program_project' => trim((string) ($item->description ?: $ppmp->title ?: 'Untitled Procurement Project')),
                            'object_code' => $objectCode,
                            'end_user' => $defaultEndUser,
                            'mode_of_procurement' => $this->mapModeOfProcurement((string) ($item->procurement_mode ?? 'Public Bidding')),
                            'sched_ads' => $startDate,
                            'sched_bids' => $startDate,
                            'sched_noa' => $endDate,
                            'sched_contract' => $endDate,
                            'source_of_funds' => $this->mapSourceOfFunds((string) ($item->source_of_fund ?? $ppmp->source_of_fund ?? 'General Fund')),
                            'mooe' => $rowIsCo ? 0.0 : $budget,
                            'co' => $rowIsCo ? $budget : 0.0,
                            'remarks' => $remarks,
                        ];
                    }
                } else {
                    $budget = (float) ($ppmp->total_budget ?? 0);
                    $result[] = [
                        'pap_code' => $papCode,
                        'program_project' => trim((string) ($ppmp->title ?: 'Untitled Procurement Project')),
                        'object_code' => $objectCode,
                        'end_user' => $defaultEndUser,
                        'mode_of_procurement' => 'Competitive Bidding (Public Bidding)',
                        'sched_ads' => "Q1 {$fy}",
                        'sched_bids' => "Q1 {$fy}",
                        'sched_noa' => "Q2 {$fy}",
                        'sched_contract' => "Q2 {$fy}",
                        'source_of_funds' => $this->mapSourceOfFunds((string) ($ppmp->source_of_fund ?? 'General Fund')),
                        'mooe' => $isCapitalOutlay ? 0.0 : $budget,
                        'co' => $isCapitalOutlay ? $budget : 0.0,
                        'remarks' => $trackerNo ?: 'Per Approved PPMP',
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * Neutralize Excel Formula / DDE injection on untrusted user strings.
     */
    public static function sanitizeExcelString(string $value): string
    {
        $clean = str_replace(["\r\n", "\r"], "\n", $value);
        // Strip non-printable XML 1.0 control characters (keep \n and \t)
        $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean);
        $trimmedLeft = ltrim($clean);
        if ($trimmedLeft !== '' && in_array($trimmedLeft[0], ['=', '+', '-', '@'], true)) {
            return "'" . $clean;
        }
        return $clean;
    }

    protected function formatPapCode(string $rawCode, string $rawName): string
    {
        if ($rawCode !== '' && $rawName !== '' && stripos($rawCode, $rawName) === false) {
            return "{$rawCode}\n{$rawName}";
        }
        return $rawCode !== '' ? $rawCode : $rawName;
    }

    /**
     * Load official 10-digit UACS Object Codes from the template's "Object Code" sheet (sheet4.xml)
     * so accounts without numeric codes (e.g. "Flood Control System") still resolve to a valid UACS code.
     *
     * @return array<string, string>
     */
    protected function loadObjectCodeLookupFromTemplate(string $templatePath): array
    {
        $lookup = [];
        $zip = new ZipArchive();
        if ($zip->open($templatePath) !== true) {
            return $lookup;
        }

        try {
            $ssXmlStr = $zip->getFromName('xl/sharedStrings.xml');
            $sheet4Str = $zip->getFromName('xl/worksheets/sheet4.xml');
            if ($ssXmlStr === false || $sheet4Str === false) {
                return $lookup;
            }

            $ssXml = @simplexml_load_string($ssXmlStr);
            $s4 = @simplexml_load_string($sheet4Str);
            if (!$ssXml || !$s4) {
                return $lookup;
            }

            $strings = [];
            foreach ($ssXml->si as $si) {
                if (isset($si->t)) {
                    $strings[] = (string) $si->t;
                } else {
                    $buf = '';
                    foreach ($si->r as $r) {
                        $buf .= (string) $r->t;
                    }
                    $strings[] = $buf;
                }
            }

            foreach ($s4->sheetData->row as $row) {
                if ((int) $row['r'] < 2) {
                    continue;
                }
                $vals = [];
                foreach ($row->c as $c) {
                    $col = preg_replace('/\d+/', '', (string) $c['r']);
                    $t = (string) $c['t'];
                    $v = isset($c->v) ? (string) $c->v : '';
                    if ($t === 's' && $v !== '') {
                        $v = $strings[(int) $v] ?? '';
                    }
                    $vals[$col] = trim($v);
                }

                $code = preg_replace('/\D+/', '', (string) ($vals['F'] ?? ''));
                if (strlen($code) !== 10) {
                    continue;
                }
                foreach (['E', 'D', 'C'] as $labelCol) {
                    $label = strtolower(trim((string) ($vals[$labelCol] ?? '')));
                    if ($label !== '' && !isset($lookup[$label])) {
                        $lookup[$label] = $code;
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return $lookup;
    }

    protected function deriveUacsObjectCode(string $rawCode, string $rawName = '', bool $isCapitalOutlay = false, array $objectCodeLookup = []): string
    {
        if (preg_match('/(\d(?:-\d{2}){2,3}-\d{2,3})/', $rawCode, $m)) {
            $digits = preg_replace('/\D+/', '', $m[1]);
            if (strlen($digits) === 8) {
                return $digits . '00';
            }
            if (strlen($digits) === 10) {
                return $digits;
            }
        }
        $digitsOnly = preg_replace('/\D+/', '', $rawCode);
        if (strlen($digitsOnly) === 10) {
            return $digitsOnly;
        }
        if (strlen($digitsOnly) === 8) {
            return $digitsOnly . '00';
        }

        // Fallback: match account title against official UACS Object Code sheet
        $candidates = array_filter([strtolower(trim($rawName)), strtolower(trim($rawCode))]);
        foreach ($candidates as $cand) {
            if (isset($objectCodeLookup[$cand])) {
                return $objectCodeLookup[$cand];
            }
            foreach ($objectCodeLookup as $label => $code) {
                if (str_contains($label, $cand) || str_contains($cand, $label)) {
                    return $code;
                }
            }
        }

        return $isCapitalOutlay ? '5060409099' : '5029999099';
    }

    protected function isCapitalOutlayCode(string $rawCode, string $uacsObjectCode, ?string $projectType): bool
    {
        if (str_starts_with($uacsObjectCode, '506') || str_starts_with($uacsObjectCode, '10')) {
            return true;
        }
        if (preg_match('/^(5-06|1-0)/', trim($rawCode))) {
            return true;
        }
        if ($projectType && stripos($projectType, 'infra') !== false) {
            return true;
        }
        return false;
    }

    protected function stripLeadingAccountCode(string $title, string $rawAccountCode, string $rawAccountName = ''): string
    {
        if ($title === '') {
            return $title;
        }
        $lines = preg_split('/\r?\n/', $title);
        while (count($lines) > 1) {
            $first = trim($lines[0]);
            $matchesCode = $rawAccountCode !== '' && (strcasecmp($first, $rawAccountCode) === 0 || stripos($first, $rawAccountCode) !== false);
            $matchesName = $rawAccountName !== '' && strcasecmp($first, $rawAccountName) === 0;
            if ($matchesCode || $matchesName) {
                array_shift($lines);
                continue;
            }
            break;
        }
        return trim(implode("\n", $lines));
    }

    protected function formatRemarks(string $rawRemarks, string $trackerNo): string
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($rawRemarks)) ?: [];
        $filteredLines = [];
        foreach ($lines as $line) {
            $cleanedLine = trim((string) preg_replace('/\b\d+(?:\.\d+)?\s*%\s*retention\b/i', '', $line));
            if ($cleanedLine !== '' && strcasecmp($cleanedLine, 'Retention') !== 0) {
                $filteredLines[] = $cleanedLine;
            }
        }
        $clean = trim(implode("\n", $filteredLines));

        if ($trackerNo !== '' && $clean !== '') {
            // Ensure clean separator if tracker number is glued directly to text without space/newline
            if (str_starts_with($clean, $trackerNo) && strlen($clean) > strlen($trackerNo)) {
                $rest = substr($clean, strlen($trackerNo));
                if (!preg_match('/^[\s\-\|\/:]/', $rest)) {
                    return $trackerNo . "\n" . ltrim($rest);
                }
            }
            if (stripos($clean, $trackerNo) === false) {
                return "{$trackerNo}\n{$clean}";
            }
            return $clean;
        }
        return $clean ?: ($trackerNo ?: 'Per Approved PPMP');
    }

    protected function mapModeOfProcurement(string $mode): string
    {
        $clean = trim($mode);
        if ($clean === '') {
            return 'Competitive Bidding (Public Bidding)';
        }

        // Exact match (case-insensitive) against official dropdown list
        foreach (self::OFFICIAL_MODES as $official) {
            if (strcasecmp(trim($official), $clean) === 0) {
                return $official;
            }
        }

        $lower = strtolower($clean);
        if (str_contains($lower, 'public bidding') || str_contains($lower, 'competitive bidding')) {
            return 'Competitive Bidding (Public Bidding)';
        }
        if (str_contains($lower, 'small value') || str_contains($lower, 'svp')) {
            return 'Small Value Procurement';
        }
        if (str_contains($lower, 'shopping')) {
            return 'Shopping - Ordinary/Regular Office Supplies & Equipment';
        }
        if (str_contains($lower, 'agency to agency') || str_contains($lower, 'agency-to-agency')) {
            return 'Negotiated Procurement - Agency to Agency';
        }
        if (str_contains($lower, 'direct contracting')) {
            return 'Direct Contracting ';
        }
        if (str_contains($lower, 'direct acquisition')) {
            return 'Direct Acquisition';
        }
        if (str_contains($lower, 'repeat order')) {
            return 'Repeat Order ';
        }
        if (str_contains($lower, 'emergency')) {
            return 'Negotiated Procurement - Emergency Cases ';
        }
        if (str_contains($lower, 'lease') || str_contains($lower, 'venue')) {
            return 'Negotiated Procurement - Lease of Real Property and Venue';
        }
        if (str_contains($lower, 'two failed')) {
            return 'Negotiated Procurement - Two Failed Biddings';
        }
        if (str_contains($lower, 'highly technical')) {
            return 'Negotiated Procurement - Highly Technical Consultants ';
        }
        if (str_contains($lower, 'community')) {
            return 'Negotiated Procurement - Community Participation';
        }
        if (str_contains($lower, 'ngo')) {
            return 'Negotiated Procurement - NGO Participation';
        }
        if (str_contains($lower, 'scientific') || str_contains($lower, 'scholarly')) {
            return 'NP - Scientific, Scholarly/Artistic Work, Exclusive Tech. & Media Service';
        }
        if (str_contains($lower, 'direct retail') || str_contains($lower, 'pol')) {
            return 'Direct Retail Purchase of POL and Airline Tickets';
        }

        return $clean;
    }

    protected function mapSourceOfFunds(string $source): string
    {
        $clean = trim($source);
        if ($clean === '') {
            return 'Regular Agency Fund (01000000)';
        }
        if (preg_match('/\(\d{8}\)$/', $clean)) {
            return $clean;
        }

        $lower = strtolower($clean);
        if (str_contains($lower, 'trust')) {
            return 'Trust Receipts (07000000)';
        }
        if (str_contains($lower, 'foreign') && str_contains($lower, 'grant')) {
            return 'Special Account - Foreign Assisted/Foreign Grants Fund (04000000)';
        }
        if (str_contains($lower, 'foreign')) {
            return 'Foreign Assisted Projects Fund (02000000)';
        }
        if (str_contains($lower, 'special') || str_contains($lower, 'sef') || str_contains($lower, '20%') || str_contains($lower, 'grant')) {
            return 'Special Account - Locally Funded/Domestic Grants Fund (03000000)';
        }
        if (str_contains($lower, 'internally generated') || str_contains($lower, 'income')) {
            return 'Internally Generated Funds (05000000)';
        }
        if (str_contains($lower, 'business') || str_contains($lower, 'revolving')) {
            return 'Business Related Funds (06000000)';
        }

        return 'Regular Agency Fund (01000000)';
    }

    protected function clearAppColumnsInRow(DOMElement $rowEl, DOMXPath $xpath, int $rowNum): void
    {
        foreach (range('A', 'N') as $col) {
            $this->clearSingleCell($xpath, $rowEl, "{$col}{$rowNum}");
        }
    }

    protected function clearSingleCell(DOMXPath $xpath, DOMElement $rowEl, string $cellRef): void
    {
        $cell = $xpath->query("./s:c[@r='{$cellRef}']", $rowEl)->item(0);
        if ($cell instanceof DOMElement) {
            $cell->removeAttribute('t');
            while ($cell->firstChild) {
                $cell->removeChild($cell->firstChild);
            }
        }
    }

    protected function getOrCreateCell(DOMDocument $dom, DOMXPath $xpath, DOMElement $rowEl, string $ns, string $col, int $rowNum, string $defaultStyle): DOMElement
    {
        $cellRef = "{$col}{$rowNum}";
        $existing = $xpath->query("./s:c[@r='{$cellRef}']", $rowEl)->item(0);
        if ($existing instanceof DOMElement) {
            $existing->setAttribute('s', $defaultStyle);
            return $existing;
        }

        $cell = $dom->createElementNS($ns, 'c');
        $cell->setAttribute('r', $cellRef);
        $cell->setAttribute('s', $defaultStyle);

        // Insert in column order before the first cell with a higher column index
        $targetColIdx = $this->colToIndex($col);
        $inserted = false;
        foreach ($xpath->query('./s:c', $rowEl) as $sibling) {
            if ($sibling instanceof DOMElement) {
                $sibCol = preg_replace('/\d+/', '', $sibling->getAttribute('r'));
                if ($this->colToIndex($sibCol) > $targetColIdx) {
                    $rowEl->insertBefore($cell, $sibling);
                    $inserted = true;
                    break;
                }
            }
        }
        if (!$inserted) {
            $rowEl->appendChild($cell);
        }

        return $cell;
    }

    protected function writeCell(DOMDocument $dom, DOMXPath $xpath, DOMElement $rowEl, string $ns, string $col, int $rowNum, string $style, string $type, mixed $value): void
    {
        $cell = $this->getOrCreateCell($dom, $xpath, $rowEl, $ns, $col, $rowNum, $style);
        if ($type === 'num') {
            $cell->removeAttribute('t');
            while ($cell->firstChild) {
                $cell->removeChild($cell->firstChild);
            }
            $vNode = $dom->createElementNS($ns, 'v', (string) $value);
            $cell->appendChild($vNode);
            return;
        }

        $strVal = (string) $value;
        if ($strVal === '') {
            $cell->removeAttribute('t');
            while ($cell->firstChild) {
                $cell->removeChild($cell->firstChild);
            }
            return;
        }

        $this->setInlineStringCell($dom, $cell, $ns, $strVal, true);
    }

    protected function writeFormulaCell(DOMDocument $dom, DOMXPath $xpath, DOMElement $rowEl, string $ns, string $col, int $rowNum, string $style, string $formula, float $cachedValue): void
    {
        $cell = $this->getOrCreateCell($dom, $xpath, $rowEl, $ns, $col, $rowNum, $style);
        $cell->removeAttribute('t');
        while ($cell->firstChild) {
            $cell->removeChild($cell->firstChild);
        }
        $fNode = $dom->createElementNS($ns, 'f', $formula);
        $vNode = $dom->createElementNS($ns, 'v', (string) $cachedValue);
        $cell->appendChild($fNode);
        $cell->appendChild($vNode);
    }

    protected function setInlineStringCell(DOMDocument $dom, DOMElement $cell, string $ns, string $value, bool $sanitizeFormula): void
    {
        $finalVal = $sanitizeFormula ? self::sanitizeExcelString($value) : $value;
        $cell->setAttribute('t', 'inlineStr');
        while ($cell->firstChild) {
            $cell->removeChild($cell->firstChild);
        }
        $isNode = $dom->createElementNS($ns, 'is');
        $tNode = $dom->createElementNS($ns, 't');
        if ($finalVal !== trim($finalVal) || str_contains($finalVal, "\n")) {
            $tNode->setAttribute('xml:space', 'preserve');
        }
        $tNode->appendChild($dom->createTextNode($finalVal));
        $isNode->appendChild($tNode);
        $cell->appendChild($isNode);
    }

    protected function colToIndex(string $col): int
    {
        $col = strtoupper($col);
        $idx = 0;
        for ($i = 0; $i < strlen($col); $i++) {
            $idx = ($idx * 26) + (ord($col[$i]) - ord('A') + 1);
        }
        return $idx;
    }
}
