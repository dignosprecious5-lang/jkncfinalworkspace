<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\DealProposal;
use App\Models\Product;
use App\Models\ProductTerm;
use Illuminate\Support\Facades\Schema;

/** Product configuration is independent of service versions and client completion. */
class ProductCatalogConfiguration
{
    public static function scope(?string $scope): string
    {
        return match (strtolower(trim((string) $scope))) {
            'service specific', 'service_specific', 'product_specific' => 'service_specific',
            'global scope', 'global' => 'global',
            'service area scope', 'service_area' => 'service_area',
            'category' => 'category',
            default => '',
        };
    }

    public function applicableTerms(Product $product)
    {
        if (! Schema::hasTable('product_terms')) { return collect(); }
        return ProductTerm::with('product')->whereRaw('LOWER(status) = ?', ['active'])
            ->orderBy('sort_order')->orderBy('id')->get()->filter(function ($term) use ($product) {
                $owner = $term->product;
                if (! $owner) {
                    return false;
                }
                return match (self::scope($term->scope)) {
                    'service_specific' => (int) $term->product_id === (int) $product->id,
                    'global' => true,
                    'service_area' => $this->overlaps($term->scope_service_area ?? $owner->service_area, $product->service_area),
                    'category' => $this->overlaps($term->scope_category ?? $owner->category, $product->category),
                    default => false,
                };
            })->values();
    }

    private function overlaps($left, $right): bool
    {
        $tokens = static function ($value): array {
            $decoded = is_string($value) ? json_decode($value, true) : null;
            $values = is_array($value) ? $value : (is_array($decoded) ? $decoded : [$value]);
            return array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? mb_strtolower(trim((string) $v)) : '', $values)));
        };
        return count(array_intersect($tokens($left), $tokens($right))) > 0;
    }

    public function requirementApplies(?string $configured, ?string $clientType): bool
    {
        $configured = mb_strtolower(trim((string) $configured));
        $actual = mb_strtolower(trim((string) $clientType));
        if (in_array($configured, ['', 'all client types', 'both'], true)) {
            return true;
        }
        if ($configured === $actual) {
            return true;
        }
        return $configured === 'business' && in_array($actual, ['business', 'sole proprietor', 'corporation', 'partnership', 'cooperative', 'juridical'], true);
    }

    public static function summarize(array $catalog, string $field): string
    {
        return collect(array_merge($catalog['services'] ?? [], $catalog['products'] ?? []))
            ->map(function ($item) use ($field) {
                $content = trim((string) ($item[$field] ?? ''));
                if ($content === '') { return ''; }
                return $field === 'scope_of_work'
                    ? (isset($item['product_id']) ? 'Product: ' : 'Service: ').$item['name']."\n".$content : $content;
            })->filter()->unique()->implode("\n\n");
    }

    public function forDeal(Deal $deal, ?DealProposal $proposal = null): array
    {
        if (is_array($proposal?->catalog_snapshot)) {
            return $proposal->catalog_snapshot;
        }
        // Legacy issued proposals have no recoverable catalog snapshot. Never inject today's defaults.
        if ($proposal && ($proposal->client_form_sent_at || $proposal->client_approved_at || in_array(strtolower((string) $proposal->status), ['approved', 'accepted', 'contracted']))) {
            return ['products' => [], 'terms' => [], 'conflicts' => [], 'legacy_issued' => true];
        }
        $items = app(DealProposalAggregationService::class)->resolveDealLineItems($deal);
        $products = [];
        $services = [];
        $terms = [];
        $headings = [];
        $conflicts = [];
        foreach ($items as $item) {
            $product = $item['model'];
            if ($product instanceof \App\Models\Service) {
                $services[$product->id] = app(ServiceCatalogConfiguration::class)->forService($product, $deal->customer_type);
                continue;
            }
            if (! $product instanceof Product || isset($products[$product->id])) {
                continue;
            }
            $requirements = (Schema::hasTable('product_requirements') ? $product->requirements()->get() : collect())->filter(fn ($r) => strtolower((string) $r->status) === 'active'
                && $this->requirementApplies($r->client_type, $deal->customer_type))->map(fn ($r) => [
                    'origin' => 'product', 'product_id' => $product->id, 'product_requirement_id' => $r->id,
                    'name' => $r->name, 'description' => $r->description, 'client_type' => $r->client_type,
                    'configuration_status' => $r->status, 'status' => 'Pending', 'source' => $r->source,
                    'evidence_type' => $r->evidence_type, 'file_required' => $r->file_required,
                    'validity_expiration' => $r->validity_expiration, 'instructions' => $r->instructions,
                    'is_mandatory' => $r->is_mandatory,
                ])->values()->all();
            $products[$product->id] = [
                'product_id' => $product->id, 'name' => $product->name ?: $product->product_name, 'sku' => $product->sku,
                'scope_of_work' => $product->scope_of_work, 'deliverables' => $product->deliverables,
                'client_responsibilities' => $product->client_responsibilities, 'exclusions' => $product->exclusions,
                'requirements' => $requirements,
            ];
            foreach ($this->applicableTerms($product) as $term) {
                $heading = mb_strtolower(trim($term->title));
                $key = hash('sha256', $heading.'|'.trim($term->content));
                if (isset($headings[$heading]) && $headings[$heading] !== $key) {
                    $conflicts[$heading] = $term->title;
                }
                $headings[$heading] = $key;
                $terms[$key] = ['id' => $term->id, 'origin' => 'product', 'product_id' => $term->product_id,
                    'title' => $term->title, 'content' => $term->content, 'scope' => self::scope($term->scope)];
            }
        }
        return ['products' => array_values($products), 'services' => array_values($services), 'terms' => array_values($terms), 'conflicts' => array_values($conflicts)];
    }

}
