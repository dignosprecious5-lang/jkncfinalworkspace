<?php

namespace App\Services\Records;

use App\Models\Company;
use App\Models\RecordClassification;
use App\Models\RecordIntakeItem;
use App\Models\RecordSource;
use Illuminate\Support\Collection;

class DocumentIntelligenceService
{
    /**
     * @param Collection<int, Company> $clients Companies already scoped to the active tenant.
     * @return array{id: string, name: string}|null
     */
    public function detectClient(?string $ocrText, Collection $clients, ?string $fallbackText = null): ?array
    {
        $combined = trim(implode("\n", array_filter([(string) $ocrText, (string) $fallbackText])));
        if ($combined === '' || $clients->isEmpty()) {
            return null;
        }

        $normalize = static fn (?string $value): string => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $value)) ?? '');
        $ocrFuzzy = static fn (string $value): string => strtr($value, ['1' => 'i', 'l' => 'i', '0' => 'o']);
        $stripSuffix = static fn (string $value): string => trim(preg_replace('/\b(?:inc|incorporated|corp|corporation|co|company|ltd|limited|llc|opc|phils|philippines)\b$/u', '', $value) ?? '');

        $document = ' '.$normalize($combined).' ';
        $fuzzyDocument = ' '.$ocrFuzzy($normalize($combined)).' ';

        preg_match_all('/^\h*(?:(?:client|customer|taxpayer|registered|company)\h+)?name(?:\h*:\h*|\h*\R\h*)([^\r\n]+)/imu', (string) $ocrText, $fields);
        $labeledNames = array_filter(array_map($normalize, $fields[1] ?? []));
        $namesFor = static fn (Company $client): array => array_values(array_unique(array_filter(array_map($normalize, [$client->company_name, $client->getRawOriginal('name')]))));

        // 1. Exact labeled taxpayer/company name match
        $matches = $clients->filter(fn (Company $client): bool => array_intersect($namesFor($client), $labeledNames) !== []);

        // 2. Full normalized company name anywhere in OCR text or filename
        if ($matches->isEmpty()) {
            $matches = $clients->filter(function (Company $client) use ($namesFor, $document): bool {
                foreach ($namesFor($client) as $name) {
                    if (str_contains($name, ' ') && str_contains($document, ' '.$name.' ')) {
                        return true;
                    }
                }

                return false;
            });
        }

        // 3. Core company name (without Inc./Corp.) or OCR-tolerant (1/l/I, 0/O) match
        if ($matches->isEmpty()) {
            $matches = $clients->filter(function (Company $client) use ($namesFor, $stripSuffix, $ocrFuzzy, $document, $fuzzyDocument): bool {
                foreach ($namesFor($client) as $name) {
                    $core = $stripSuffix($name);
                    if ($core !== '' && (str_contains($core, ' ') || mb_strlen($core) >= 6)) {
                        if (str_contains($document, ' '.$core.' ') || str_contains($fuzzyDocument, ' '.$ocrFuzzy($core).' ')) {
                            return true;
                        }
                    }
                }

                return false;
            });
        }

        // 4. Typo/OCR-tolerant line matching (e.g. "UVERSAL MANAGEMENT CORPORATION" -> "Universal Management Corporation")
        if ($matches->isEmpty()) {
            $lines = array_values(array_filter(array_map(
                $normalize,
                preg_split('/\r\n|\r|\n/', $combined) ?: [],
            ), static fn (string $line): bool => mb_strlen($line) >= 6));

            $bestScore = 0.0;
            $scored = [];

            foreach ($clients as $client) {
                $clientBest = 0.0;
                foreach ($namesFor($client) as $name) {
                    $targets = array_values(array_unique(array_filter([$name, $stripSuffix($name)])));
                    foreach ($targets as $target) {
                        $targetLen = strlen($target);
                        if ($targetLen < 8) {
                            continue;
                        }
                        foreach ($lines as $line) {
                            $lineCore = $stripSuffix($line);
                            foreach ([$line, $lineCore] as $candidate) {
                                $candLen = strlen($candidate);
                                if ($candLen < 6 || abs($candLen - $targetLen) > max(4, (int) floor($targetLen * 0.25))) {
                                    continue;
                                }
                                $pct = 0.0;
                                similar_text($ocrFuzzy($target), $ocrFuzzy($candidate), $pct);
                                if ($pct >= 85.0 && $pct > $clientBest) {
                                    $clientBest = $pct;
                                }
                            }
                        }
                    }
                }

                if ($clientBest >= 85.0) {
                    $scored[] = ['client' => $client, 'score' => $clientBest];
                    if ($clientBest > $bestScore) {
                        $bestScore = $clientBest;
                    }
                }
            }

            if ($bestScore >= 85.0) {
                $top = array_values(array_filter($scored, static fn (array $entry): bool => $entry['score'] >= ($bestScore - 2.0)));
                if (count($top) === 1) {
                    $matches = collect([$top[0]['client']]);
                }
            }
        }

        // 5. Sliding word-window fuzzy match for client names embedded inside sentences/paragraphs
        if ($matches->isEmpty()) {
            $docWords = array_values(array_filter(explode(' ', trim($fuzzyDocument))));
            $docWordCount = count($docWords);

            if ($docWordCount > 0) {
                $bestScore = 0.0;
                $scored = [];

                foreach ($clients as $client) {
                    $clientBest = 0.0;
                    foreach ($namesFor($client) as $name) {
                        $core = $stripSuffix($name);
                        if ($core === '' || strlen($core) < 8) {
                            continue;
                        }
                        $fuzzyCore = $ocrFuzzy($core);
                        $coreWords = array_values(array_filter(explode(' ', $fuzzyCore)));
                        $wCount = count($coreWords);
                        if ($wCount === 0 || $wCount > $docWordCount) {
                            continue;
                        }

                        $limit = min($docWordCount - $wCount, 2500);
                        for ($i = 0; $i <= $limit; $i++) {
                            $window = implode(' ', array_slice($docWords, $i, $wCount));
                            if (abs(strlen($window) - strlen($fuzzyCore)) > max(4, (int) floor(strlen($fuzzyCore) * 0.25))) {
                                continue;
                            }
                            $pct = 0.0;
                            similar_text($fuzzyCore, $window, $pct);
                            if ($pct >= 84.0 && $pct > $clientBest) {
                                $clientBest = $pct;
                                if ($clientBest >= 98.0) {
                                    break 2;
                                }
                            }
                        }
                    }

                    if ($clientBest >= 84.0) {
                        $scored[] = ['client' => $client, 'score' => $clientBest];
                        if ($clientBest > $bestScore) {
                            $bestScore = $clientBest;
                        }
                    }
                }

                if ($bestScore >= 84.0) {
                    $top = array_values(array_filter($scored, static fn (array $entry): bool => $entry['score'] >= ($bestScore - 2.0)));
                    if (count($top) === 1) {
                        $matches = collect([$top[0]['client']]);
                    }
                }
            }
        }

        if ($matches->count() !== 1) {
            return null;
        }

        $client = $matches->first();

        return ['id' => (string) $client->id, 'name' => $client->company_name ?: $client->name];
    }

    /**
     * Analyze an intake item and detect the best matching Title, External Reference,
     * Classification, Index, Source, and Document Date from the document text.
     *
     * @return array{
     *     title: string|null,
     *     external_reference_number: string|null,
     *     classification_id: string|null,
     *     index_id: string|null,
     *     source: string|null,
     *     document_date: string|null
     * }
     */
    public function detect(RecordIntakeItem $item): array
    {
        $tenantId = $item->tenant_id;
        $companyId = $item->company_id;

        $master = $item->files()->where('file_role', 'master')->first()
            ?? $item->files()->first();

        $ocrText = trim((string) ($master?->ocr_text ?? ''));
        $textToAnalyze = trim(implode("\n", array_filter([
            $ocrText,
            $item->title,
            $master?->original_name,
        ])));

        if ($textToAnalyze === '') {
            return [
                'title' => $item->title,
                'external_reference_number' => $item->external_reference_number,
                'classification_id' => $item->suggested_classification_id,
                'index_id' => $item->suggested_index_id,
                'source' => $item->source,
                'document_date' => $item->document_date?->format('Y-m-d'),
            ];
        }

        $classifications = RecordClassification::query()
            ->when(
                $tenantId === null || $tenantId === '',
                static fn ($q) => $q->where(static fn ($inner) => $inner->whereNull('tenant_id')->orWhere('tenant_id', '')),
                static fn ($q) => $q->where('tenant_id', $tenantId),
            )
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->with(['indexes' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('code')])
            ->get()
            ->sortBy('code', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $detectedTitle = $this->detectTitle($ocrText);
        $detectedExternalRef = $item->external_reference_number ?: $this->detectExternalReference($ocrText !== '' ? $ocrText : $textToAnalyze);
        $detectedClassificationId = $item->suggested_classification_id;
        $detectedIndexId = $item->suggested_index_id;
        $detectedSource = $item->source;
        $detectedDate = $item->document_date?->format('Y-m-d');

        $lowerText = strtolower($textToAnalyze);

        // 1. Search for specific index matches first
        $bestIndex = null;
        $bestClassification = null;

        $indexPatterns = [
            '2303' => ['2303', 'bir form 2303', 'certificate of registration'],
            '2307' => ['2307', 'bir form 2307', 'creditable tax', 'withholding tax'],
            '1601c' => ['1601c', '1601-c'],
            'board resolution' => ['board resolution', 'trustee resolution', 'trustees resolution', 'resolution no'],
            'minutes' => ['minutes of', 'board minutes', 'meeting minutes'],
            'general information sheet' => ['general information sheet', 'gis'],
            'gis' => ['general information sheet', 'gis'],
            'secretary' => ['secretary certificate', "secretary's certificate", 'sec cert', 'corporate secretary'],
            'incorporation' => ['certificate of incorporation', 'articles of incorporation', 'by-laws'],
            'articles' => ['certificate of incorporation', 'articles of incorporation', 'by-laws'],
            'bank' => ['bank statement', 'bank maintenance', 'deposit confirmation', 'bank account'],
            'contract' => ['memorandum of agreement', 'contract of', 'service agreement', 'lease agreement', 'deed of', 'notice of award', 'notice to proceed', 'purchase order'],
            'agreement' => ['memorandum of agreement', 'agreement', 'contract of', 'deed of'],
            'legal' => ['memorandum of agreement', 'affidavit', 'notarized', 'deed of', 'contract of'],
            'policy' => ['policy', 'policies', 'standard operating procedure', 'sop'],
            'sop' => ['standard operating procedure', 'sop', 'operational policies'],
            'land title' => ['transfer certificate of title', 'land title', 'tct', 'oct'],
            'letter' => ['dear ', 'correspondence', 'memorandum', 'notice of award', 'notice to proceed'],
            'memo' => ['employment memo', 'personnel notice', 'memorandum'],
            'permit' => ["mayor's permit", 'business permit', 'sanitary permit', 'barangay clearance'],
            'financial' => ['financial statement', 'balance sheet', 'income statement', 'official receipt', 'sales invoice'],
        ];

        foreach ($classifications as $classification) {
            foreach ($classification->indexes as $index) {
                $indexNameLower = strtolower($index->name);
                $indexCodeLower = strtolower($index->code);

                if (preg_match('/\b'.preg_quote($indexCodeLower, '/').'\b/i', $lowerText)) {
                    $bestIndex = $index;
                    $bestClassification = $classification;
                    break 2;
                }

                foreach ($indexPatterns as $category => $terms) {
                    if (str_contains($indexNameLower, $category)) {
                        foreach ($terms as $term) {
                            $matched = strlen($term) <= 4
                                ? (bool) preg_match('/\b'.preg_quote($term, '/').'\b/i', $lowerText)
                                : str_contains($lowerText, $term);

                            if ($matched) {
                                $bestIndex = $index;
                                $bestClassification = $classification;
                                break 3;
                            }
                        }
                    }
                }
            }

            $classNameLower = strtolower($classification->name);
            $classCodeLower = strtolower($classification->code);
            if ($bestClassification === null) {
                $isYearLikeCode = (bool) preg_match('/^(?:19|20)\d{2}$/', $classCodeLower);
                if ((! $isYearLikeCode && preg_match('/\b'.preg_quote($classCodeLower, '/').'\b/i', $lowerText)) ||
                    (strlen($classNameLower) > 4 && str_contains($lowerText, $classNameLower))) {
                    $bestClassification = $classification;
                }
            }
        }

        // Fallback category match to standard classification codes if no index matched directly
        if ($bestClassification === null) {
            $classCodeFallbacks = [
                '401' => ['bir', 'bureau of internal revenue', 'certificate of registration', '2303', '2307', 'tax', 'tin'],
                '301' => ['securities and exchange', 'general information sheet', 'board resolution', 'articles of incorporation', "secretary's certificate"],
                '901' => ['memorandum of agreement', 'contract', 'deed of', 'affidavit', 'legal'],
                '801' => ['bank statement', 'bdo', 'rcbc', 'bpi', 'metrobank', 'bank account'],
                '701' => ['invoice', 'official receipt', 'financial statement', 'billing statement', 'voucher'],
                '601' => ['business permit', "mayor's permit", 'permit', 'license', 'compliance'],
                '1001' => ['standard operating procedure', 'sop', 'work order', 'delivery receipt', 'operations'],
                '1101' => ['transfer certificate of title', 'land title', 'real property'],
                '2001' => ['memorandum', 'letter', 'correspondence'],
                '201' => ['employment', 'personnel', 'employee', 'payroll'],
            ];

            foreach ($classCodeFallbacks as $code => $terms) {
                foreach ($terms as $term) {
                    $matched = strlen($term) <= 4
                        ? (bool) preg_match('/\b'.preg_quote($term, '/').'\b/i', $lowerText)
                        : str_contains($lowerText, $term);

                    if ($matched) {
                        $found = $classifications->first(fn (RecordClassification $c) => $c->code === $code);
                        if ($found) {
                            $bestClassification = $found;
                            break 2;
                        }
                    }
                }
            }
        }

        if ($bestClassification !== null) {
            $detectedClassificationId = (string) $bestClassification->id;
            if ($bestIndex !== null) {
                $detectedIndexId = (string) $bestIndex->id;
            }
        }

        // 2. Detect source if empty
        if (blank($detectedSource)) {
            if (preg_match('/^\h*(?:source|issued by|sender|from)\h*:\h*([^\r\n]{2,255})/imu', $ocrText, $issuer)) {
                $detectedSource = trim($issuer[1]);
            } else {
                $detectedSource = $this->detectSource($lowerText, $tenantId, $companyId);
            }
        }

        // 3. Detect document date if empty
        if (blank($detectedDate)) {
            $detectedDate = $this->detectDate($ocrText !== '' ? $ocrText : $textToAnalyze);
        }

        return [
            'title' => $detectedTitle,
            'external_reference_number' => $detectedExternalRef,
            'classification_id' => $detectedClassificationId,
            'index_id' => $detectedIndexId,
            'source' => $detectedSource,
            'document_date' => $detectedDate,
        ];
    }

    /**
     * Extract a clean document title directly from OCR text.
     */
    private function detectTitle(string $ocrText): ?string
    {
        if ($ocrText === '') {
            return null;
        }

        $knownTitles = [
            'CERTIFICATE OF REGISTRATION' => 'Certificate of Registration',
            'MEMORANDUM OF AGREEMENT' => 'Memorandum of Agreement',
            'GENERAL INFORMATION SHEET' => 'General Information Sheet',
            'CERTIFICATE OF INCORPORATION' => 'Certificate of Incorporation',
            'ARTICLES OF INCORPORATION' => 'Articles of Incorporation',
            "SECRETARY'S CERTIFICATE" => "Secretary's Certificate",
            'SECRETARY CERTIFICATE' => "Secretary's Certificate",
            'BOARD RESOLUTION' => 'Board Resolution',
            'MINUTES OF THE MEETING' => 'Minutes of the Meeting',
            'MINUTES OF MEETING' => 'Minutes of Meeting',
            'OFFICIAL RECEIPT' => 'Official Receipt',
            'SALES INVOICE' => 'Sales Invoice',
            'BILLING STATEMENT' => 'Billing Statement',
            'AUDITED FINANCIAL STATEMENTS' => 'Audited Financial Statements',
            'TAX CLEARANCE' => 'Tax Clearance',
            'AUTHORITY TO PRINT' => 'Authority to Print',
            "MAYOR'S PERMIT" => "Mayor's Permit",
            'BUSINESS PERMIT' => 'Business Permit',
            'TRANSFER CERTIFICATE OF TITLE' => 'Transfer Certificate of Title',
            'DEED OF ABSOLUTE SALE' => 'Deed of Absolute Sale',
            'CONTRACT OF LEASE' => 'Contract of Lease',
            'SERVICE AGREEMENT' => 'Service Agreement',
            'NON-DISCLOSURE AGREEMENT' => 'Non-Disclosure Agreement',
            'NOTICE OF AWARD' => 'Notice of Award',
            'NOTICE TO PROCEED' => 'Notice to Proceed',
            'PURCHASE ORDER' => 'Purchase Order',
            'DELIVERY RECEIPT' => 'Delivery Receipt',
            'WORK ORDER' => 'Work Order',
        ];

        $upper = strtoupper($ocrText);
        $fuzzyUpper = strtr($upper, ['1' => 'I', '0' => 'O', '|' => 'I']);
        $baseTitle = null;

        foreach ($knownTitles as $needle => $label) {
            if (str_contains($upper, $needle) || str_contains($fuzzyUpper, strtr($needle, ['1' => 'I', '0' => 'O']))) {
                $baseTitle = $label;
                break;
            }
        }

        if ($baseTitle === null) {
            if (preg_match('/\b2303\b/', $upper)) {
                $baseTitle = 'Certificate of Registration (BIR Form 2303)';
            } elseif (preg_match('/\b2307\b/', $upper)) {
                $baseTitle = 'Certificate of Creditable Tax Withheld at Source (BIR Form 2307)';
            } elseif (preg_match('/\b1601[\-\s]?c\b/i', $upper)) {
                $baseTitle = 'Monthly Remittance Return (BIR Form 1601-C)';
            }
        }

        // Try extracting the entity / company name from the document to make the title descriptive
        $entity = $this->detectEntityName($ocrText);

        if ($baseTitle !== null) {
            return $entity !== null ? "{$baseTitle} — {$entity}" : $baseTitle;
        }

        // Fallback: find the first meaningful heading line in the document text
        $skipPatterns = [
            '/^repub/i',
            '/pilipinas|philippines/i',
            '/^department of/i',
            '/^kagawaran/i',
            '/^kawanihan/i',
            '/^bureau of internal revenue/i',
            '/^revenue (region|district)/i',
            '/^city of /i',
            '/^municipality of /i',
            '/^page \d+/i',
            '/^bir form/i',
            '/^revised /i',
            '/^camscanner\b/i',
            '/^scanned\s+(with|by)\b/i',
        ];

        $lines = preg_split('/\r\n|\r|\n/', $ocrText) ?: [];
        foreach (array_slice($lines, 0, 15) as $line) {
            $clean = trim(preg_replace('/\s+/', ' ', $line) ?? '');
            if (strlen($clean) < 6 || strlen($clean) > 110) {
                continue;
            }
            if (! preg_match('/[A-Za-z]{3,}/', $clean)) {
                continue;
            }
            // Reject garbled OCR lines with noisy punctuation/symbols (e.g. "REPUBL .. ,;~ .~ILIPINAS")
            $compact = preg_replace('/\s+/', '', $clean) ?? '';
            $noiseCount = preg_match_all('/[^A-Za-z0-9\-&\(\)\/\.\',]/', $compact);
            if (preg_match('/[\.,;~_`]{2,}/', $clean) || ($compact !== '' && ($noiseCount / strlen($compact)) > 0.15)) {
                continue;
            }

            $skip = false;
            foreach ($skipPatterns as $pattern) {
                if (preg_match($pattern, $clean)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }

            return $clean;
        }

        return null;
    }

    private function detectEntityName(string $text): ?string
    {
        $suffix = '(?:INC\.?|CORP\.?|CORPORATION|LLC|LTD\.?|CO\.(?!\w)|ENTERPRISES|HOLDINGS|TRADING)';
        $excludePattern = '/PHILIPPINES|REVENUE|INTERNAL|SECURITIES\s+AND\s+EXCHANGE|COMMISSION|EXCHANGE\s+CO/i';

        // 1. Prefer an explicit NAME / TAXPAYER NAME label on the same line
        if (preg_match('/\b(?:TAXPAYER\s+)?NAME\s*[:\-]?\s*([A-Z0-9][A-Z0-9&\-\., ]{1,55}\b'.$suffix.')(?!\w)/', $text, $m)) {
            $candidate = trim(preg_replace('/[ ]+/', ' ', $m[1]) ?? '');
            if (strlen($candidate) >= 4 && strlen($candidate) <= 80 && ! preg_match($excludePattern, $candidate)) {
                return $candidate;
            }
        }

        // 2. Otherwise search line-by-line (never crossing newlines)
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            if (preg_match('/\b([A-Z0-9][A-Z0-9&\-\., ]{1,55}\b'.$suffix.')(?!\w)/', $line, $m)) {
                $candidate = trim(preg_replace('/[ ]+/', ' ', $m[1]) ?? '');
                $candidate = preg_replace('/^.*\bNAME\s*[:\-]?\s*/i', '', $candidate) ?? $candidate;
                $candidate = trim($candidate);

                if (strlen($candidate) >= 4 && strlen($candidate) <= 80 && ! preg_match($excludePattern, $candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * Extract External Reference No. (OCN, SEC Reg No., Certificate No., Resolution No., Ref No., Invoice No., TIN).
     */
    private function detectExternalReference(string $text): ?string
    {
        $patterns = [
            // BIR OCN (e.g. "OCN 2RC0000601114" or "OCN: 3RC0001234567")
            '/\bOCN\s*[:#\-_.,\s]*([A-Z0-9][A-Z0-9\-]{5,24})\b/i',
            // Company / SEC Registration No. (e.g. "SEC Reg. No. _C199901204", "Company Registration No. 2022010038093-01")
            '/\b(?:Company|SEC)\s+Reg(?:istration)?\.?\s*No\.?\s*[:#\-_.,\s]*([A-Z0-9][A-Z0-9\-]{4,28})\b/i',
            // Certificate / Permit / Resolution / Reference / Document / Invoice / OR No.
            '/\b(?:Cert(?:ificate)?|Resolution|Permit|Document|Ref(?:erence)?|Invoice|O\.?R\.?|Receipt)\s*(?:No\.?|Number|#)\s*[:\-_.,\s]*([A-Z0-9][A-Z0-9\-\/]{2,28})\b/i',
            // TIN fallback (e.g. "432-443-154-000")
            '/\b(\d{3}-\d{3}-\d{3}(?:-\d{3,5})?)\b/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $ref = trim($m[1], " \t\n\r\0\x0B.,;:");
                if (strlen($ref) >= 3 && preg_match('/\d/', $ref)) {
                    return $ref;
                }
            }
        }

        return null;
    }

    private function detectSource(string $lowerText, string $tenantId, string $companyId): ?string
    {
        $activeSources = RecordSource::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->active()
            ->pluck('name')
            ->all();

        $pick = static function (string $preferred) use ($activeSources): string {
            foreach ($activeSources as $name) {
                if (strcasecmp($name, $preferred) === 0) {
                    return $name;
                }
            }

            return $preferred;
        };

        if (preg_match('/\b(bir|tax|revenue|2303|2307|1601c|ocn)\b/i', $lowerText) || str_contains($lowerText, 'bureau of internal revenue')) {
            return $pick('Bureau of Internal Revenue');
        }
        if (preg_match('/\b(sec|gis)\b/i', $lowerText) || str_contains($lowerText, 'securities and exchange') || str_contains($lowerText, 'general information sheet') || str_contains($lowerText, 'articles of incorporation')) {
            return $pick('Securities and Exchange Commission');
        }
        if (str_contains($lowerText, 'board resolution') || str_contains($lowerText, 'board of directors')) {
            return $pick('Board of Directors');
        }
        if (str_contains($lowerText, 'corporate secretary') || str_contains($lowerText, 'sec cert') || str_contains($lowerText, "secretary's certificate")) {
            return $pick('Corporate Secretary');
        }
        if (preg_match('/\brcbc\b/i', $lowerText)) {
            return $pick('RCBC');
        }
        if (preg_match('/\bbdo\b/i', $lowerText)) {
            return $pick('BDO');
        }
        if (preg_match('/\bbpi\b/i', $lowerText)) {
            return $pick('BPI');
        }
        if (str_contains($lowerText, 'operation') || str_contains($lowerText, 'delivery') || str_contains($lowerText, 'job order') || str_contains($lowerText, 'memorandum of agreement')) {
            return $pick('Management');
        }

        return null;
    }

    private function detectDate(string $text): ?string
    {
        $lowerText = strtolower($text);

        // 1. Spelled-out dates: "February 15, 2013" or "15 February 2013"
        $months = 'january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec';
        if (preg_match('/\b('.$months.')\.?\s+(\d{1,2}),?\s+(\d{4})\b/i', $lowerText, $m)) {
            $ts = strtotime("{$m[1]} {$m[2]}, {$m[3]}");
            if ($ts !== false) {
                return date('Y-m-d', $ts);
            }
        }
        if (preg_match('/\b(\d{1,2})\s+('.$months.')\.?,?\s+(\d{4})\b/i', $lowerText, $m)) {
            $ts = strtotime("{$m[1]} {$m[2]} {$m[3]}");
            if ($ts !== false) {
                return date('Y-m-d', $ts);
            }
        }

        // 2. MM/DD/YYYY or MM-DD-YYYY
        if (preg_match('/\b(0?[1-9]|1[0-2])[\/\-](0?[1-9]|[12]\d|3[01])[\/\-]((?:19|20)\d{2})\b/', $lowerText, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[1], (int) $m[2]);
        }

        // 3. YYYY-MM-DD or YYYY/MM/DD
        if (preg_match('/\b((?:19|20)\d{2})[\/\-](0?[1-9]|1[0-2])[\/\-](0?[1-9]|[12]\d|3[01])\b/', $lowerText, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // 4. Fuzzy OCR date like "02i15/~01.3"
        if (preg_match('#(0?[1-9]|1[0-2])[i/\-.](0?[1-9]|[12]\d|3[01])[i/\-.~]([~2\d][\d.]{2,4})#', $lowerText, $m)) {
            $yearDigits = preg_replace('/[^\d]/', '', str_replace('~', '2', $m[3]));
            if (strlen((string) $yearDigits) === 4) {
                return sprintf('%04d-%02d-%02d', (int) $yearDigits, (int) $m[1], (int) $m[2]);
            }
        }

        return null;
    }
}
