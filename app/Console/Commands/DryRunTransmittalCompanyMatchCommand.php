<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Transmittal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Strictly read-only Dry-Run Matching Report for historical Transmittals vs Companies.
 * Performs ZERO database writes, deletes, or updates.
 */
class DryRunTransmittalCompanyMatchCommand extends Command
{
    protected $signature = 'ordo:transmittals-dry-run-match {--json : Output report as JSON}';

    protected $description = 'Generate a strictly read-only dry-run report categorizing historical transmittals into verified unique, ambiguous, conflicting, or unmatched company matches.';

    private const INTERNAL_OFFICE_NAMES = [
        'john kelly & company',
        'john kelly and company',
        'jk & c inc.',
        'jk&c inc.',
        'jk&c office',
        'john kelly and company - jk&c inc',
        'jk&c inc. - john kelly and company',
    ];

    public function handle(): int
    {
        if (! Schema::hasTable('companies') || ! Schema::hasTable('transmittals')) {
            $this->warn('Required tables (companies, transmittals) are not present.');

            return self::SUCCESS;
        }

        $companiesByNormalizedName = Company::query()
            ->get(['id', 'company_name', 'name'])
            ->groupBy(static fn (Company $co): string => strtolower(trim((string) ($co->company_name ?: $co->name))));

        $report = [
            'verified_unique' => [],
            'ambiguous_duplicate_company' => [],
            'conflicting_candidates' => [],
            'unmatched_external' => [],
        ];

        foreach (Transmittal::query()->orderBy('id')->cursor() as $trn) {
            $ref = (string) ($trn->tracking_number ?: $trn->transmittal_no ?: ('#' . $trn->id));
            $candidates = collect([
                'processing_company' => $trn->processing_company ?? null,
                'related_company' => $trn->related_company ?? null,
                'receiver_affiliation' => $trn->receiver_affiliation ?? null,
                'party_name' => $trn->party_name ?? null,
            ])
                ->map(static fn ($val): string => is_string($val) ? trim($val) : '')
                ->filter(static fn (string $val): bool => $val !== '' && ! in_array(strtolower($val), self::INTERNAL_OFFICE_NAMES, true));

            $matchedCompanyIds = [];
            $hasAmbiguous = false;

            foreach ($candidates as $field => $rawName) {
                $norm = strtolower($rawName);
                $matches = $companiesByNormalizedName->get($norm);
                if (! $matches || $matches->isEmpty()) {
                    continue;
                }
                if ($matches->count() > 1) {
                    $hasAmbiguous = true;
                } else {
                    $matchedCompanyIds[(string) $matches->first()->id] = [
                        'company_id' => $matches->first()->id,
                        'company_name' => $matches->first()->company_name,
                        'matched_field' => $field,
                        'raw_value' => $rawName,
                    ];
                }
            }

            if ($hasAmbiguous) {
                $report['ambiguous_duplicate_company'][] = ['transmittal_id' => $trn->id, 'ref' => $ref, 'candidates' => $candidates->all()];
            } elseif (count($matchedCompanyIds) > 1) {
                $report['conflicting_candidates'][] = ['transmittal_id' => $trn->id, 'ref' => $ref, 'matches' => array_values($matchedCompanyIds)];
            } elseif (count($matchedCompanyIds) === 1) {
                $match = reset($matchedCompanyIds);
                $report['verified_unique'][] = ['transmittal_id' => $trn->id, 'ref' => $ref] + $match;
            } else {
                $report['unmatched_external'][] = ['transmittal_id' => $trn->id, 'ref' => $ref, 'candidates' => $candidates->all()];
            }
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->info('ORDO Transmittal <-> Company Read-Only Dry-Run Report (0 DB writes)');
        $this->table(['Category', 'Count'], [
            ['VERIFIED_UNIQUE_MATCH', count($report['verified_unique'])],
            ['AMBIGUOUS_DUPLICATE_COMPANY', count($report['ambiguous_duplicate_company'])],
            ['CONFLICTING_CANDIDATES', count($report['conflicting_candidates'])],
            ['UNMATCHED_EXTERNAL', count($report['unmatched_external'])],
        ]);

        return self::SUCCESS;
    }
}
