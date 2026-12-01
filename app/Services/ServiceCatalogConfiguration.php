<?php

namespace App\Services;

use App\Models\Service;
use Illuminate\Support\Facades\Schema;

/** Reads Service Master/version data; never substitutes product configuration. */
class ServiceCatalogConfiguration
{
    public function forService(Service $service, ?string $clientType): array
    {
        $version = $service->activeVersion;
        $requirements = $version && Schema::hasTable('service_requirements') ? $version->requirements()->get() : collect();
        $requirements = $requirements->filter(function ($requirement) use ($clientType) {
            $status = strtolower(trim((string) $requirement->status));
            $type = strtolower(trim((string) $requirement->client_type));
            return ! in_array($status, ['inactive', 'disabled', 'archived'], true)
                && (in_array($type, ['', 'all', 'both', 'all client types'], true)
                    || app(ProductCatalogConfiguration::class)->requirementApplies($type, $clientType));
        })->map(fn ($requirement) => [
            'origin' => 'service', 'service_id' => $service->id,
            'service_version_id' => $version->id, 'service_requirement_id' => $requirement->id,
            'name' => $requirement->requirement_name ?: $requirement->name,
            'description' => $requirement->description, 'client_type' => $requirement->client_type,
            'configuration_status' => $requirement->status, 'status' => 'Pending',
            'source' => $requirement->source, 'evidence_type' => $requirement->evidence_type,
            'file_required' => (bool) $requirement->file_required,
            'validity_expiration' => $requirement->validity_expiration,
            'instructions' => $requirement->instructions, 'is_mandatory' => (bool) $requirement->is_mandatory,
        ])->values()->all();

        $terms = collect();
        if ($version && Schema::hasTable('service_terms')) {
            // Reuse the existing Global -> Area -> Category -> Specific priority resolver.
            $terms = Schema::hasTable('service_term_library')
                ? $version->resolved_terms
                : $version->serviceTerms()->whereRaw('LOWER(status) = ?', ['active'])->orderBy('sort_order')->get();
        }
        return [
            'type' => 'SERVICE', 'service_id' => $service->id, 'service_version_id' => $version?->id,
            'name' => $service->name ?: $service->service_name,
            'sku' => $service->service_code ?: $service->service_id,
            'scope_of_work' => $version?->scope_of_work ?: $service->service_description,
            'deliverables' => $version?->deliverables,
            'client_responsibilities' => $version?->client_responsibilities, 'exclusions' => $version?->exclusions,
            'requirements' => $requirements,
            'terms' => $terms->map(fn ($term) => [
                'id' => $term->id, 'origin' => 'service', 'service_id' => $service->id,
                'title' => $term->title, 'content' => $term->content,
                'scope' => $term->scope, 'resolved_source' => $term->resolved_source,
            ])->values()->all(),
            'commercial' => [
                'price' => is_numeric($version?->standard_price ?? $service->price_fee) ? (float) ($version?->standard_price ?? $service->price_fee) : null,
                'pricing_model' => $version?->pricing_model, 'currency' => $version?->currency,
                'tax_treatment' => $version?->tax_treatment ?: $service->tax_type,
                'payment_structure' => $version?->payment_structure,
            ],
        ];
    }
}
