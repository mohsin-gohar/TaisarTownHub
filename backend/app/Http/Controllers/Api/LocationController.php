<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\PropertyCategory;
use App\Models\Sector;
use App\Support\TaiserTownPhases;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Location & category structures (Taisar Town sectors/blocks + property
 * categories). Reads are public; writes require properties.approve (platform).
 */
class LocationController extends Controller
{
    use AuthorizesApi;

    public function index(Request $request)
    {
        return $this->catalogue(false);
    }

    /**
     * GET /api/locations/admin — the management catalogue, including inactive
     * sectors so an administrator can re-activate or re-phase them safely.
     */
    public function adminIndex(Request $request)
    {
        $this->requirePermission($request, 'properties.approve');

        return $this->catalogue(true);
    }

    private function catalogue(bool $includeInactive)
    {
        // Count public listings with correlated subqueries instead of
        // issuing one COUNT query for every sector while mapping the result.
        $sectorModels = Sector::query()
            ->when(!$includeInactive, fn ($q) => $q->where('is_active', true))
            ->withCount(['properties as public_listing_count' => fn ($q) => $q->publiclyVisible()])
            ->with(['blocks' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $sectors = $sectorModels
            ->map(fn (Sector $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'slug' => $s->slug,
                'phase' => $s->phase,
                'phase_label' => $s->phase ? TaiserTownPhases::label($s->phase) : null,
                'description' => $s->description,
                'is_active' => (bool) $s->is_active,
                'blocks' => $s->blocks->map(fn (Block $b) => [
                    'id' => $b->id, 'name' => $b->name, 'slug' => $b->slug,
                ])->values(),
                'listing_count' => (int) $s->public_listing_count,
            ]);

        $phaseCounts = $sectorModels
            ->groupBy(function (Sector $s) {
                $phase = TaiserTownPhases::normalize($s->phase);

                return TaiserTownPhases::isCanonical($phase) ? $phase : '';
            })
            ->map->count();

        // Same aggregate strategy for categories; this keeps query count
        // constant as the number of categories grows.
        $categories = PropertyCategory::where('is_active', true)
            ->withCount(['properties as public_listing_count' => fn ($q) => $q->publiclyVisible()])
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PropertyCategory $c) => [
                'id' => $c->id,
                'key' => $c->key,
                'name' => $c->name,
                'group' => $c->group,
                'icon' => $c->icon,
                'listing_count' => (int) $c->public_listing_count,
            ]);

        return response()->json([
            'success' => true,
            'sectors' => $sectors,
            'phases' => collect(TaiserTownPhases::CANONICAL)->map(fn (string $phase) => [
                'key' => $phase,
                'label' => TaiserTownPhases::label($phase),
                'sector_count' => (int) ($phaseCounts[$phase] ?? 0),
            ])->values(),
            'unassigned_sector_count' => (int) ($phaseCounts[''] ?? 0),
            'categories' => $categories,
        ]);
    }

    public function storeSector(Request $request)
    {
        $this->requirePermission($request, 'properties.approve');

        $request->validate([
            'name' => 'required|string|max:100',
            'phase' => 'required|string|max:50',
            'description' => 'nullable|string|max:2000',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
        ]);

        $phase = TaiserTownPhases::normalize($request->input('phase'));
        if (!TaiserTownPhases::isCanonical($phase)) {
            return response()->json([
                'success' => false,
                'message' => 'Phase must be one of: Phase 1, Phase 2, Phase 3 / New Balloting.',
            ], 422);
        }

        $name = trim((string) $request->input('name'));
        if ($this->sectorNameExists($name)) {
            return response()->json([
                'success' => false,
                'message' => 'A sector with this name already exists.',
                'errors' => ['name' => ['A sector with this name already exists.']],
            ], 422);
        }

        $slug = Str::slug($name) ?: 'sector-' . bin2hex(random_bytes(3));
        if (Sector::withTrashed()->where('slug', $slug)->exists()) {
            $slug .= '-' . bin2hex(random_bytes(2));
        }

        $sector = Sector::create([
            'id' => 'sec_' . bin2hex(random_bytes(8)),
            'name' => $name,
            'slug' => $slug,
            'phase' => $phase,
            'description' => $request->description,
            'sort_order' => $request->get('sort_order', 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->writeAudit($request, 'sector.create', $sector->id, "Sector created: {$sector->name}", [
            'entity_type' => 'sector',
            'entity_id' => $sector->id,
            'metadata' => ['phase' => $phase],
        ]);

        return response()->json(['success' => true, 'sector' => $sector], 201);
    }

    /**
     * PATCH /api/locations/sectors/{id}
     *
     * Edits an existing sector in place. The slug and id never change so
     * existing listings, saved searches and links keep resolving; deactivation
     * is used instead of deletion to preserve history.
     */
    public function updateSector(Request $request, string $id)
    {
        $this->requirePermission($request, 'properties.approve');

        $sector = Sector::find($id);
        if (!$sector) {
            return response()->json(['success' => false, 'message' => 'Sector not found.'], 404);
        }

        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'phase' => 'sometimes|string|max:50',
            'description' => 'sometimes|nullable|string|max:2000',
            'sort_order' => 'sometimes|integer|min:0|max:9999',
            'is_active' => 'sometimes|boolean',
        ]);

        $changes = [];

        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);
            if ($name === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Sector name is required.',
                    'errors' => ['name' => ['Sector name is required.']],
                ], 422);
            }
            if ($this->sectorNameExists($name, $sector->id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'A sector with this name already exists.',
                    'errors' => ['name' => ['A sector with this name already exists.']],
                ], 422);
            }
            $changes['name'] = $name;
        }

        if (array_key_exists('phase', $data)) {
            $phase = TaiserTownPhases::normalize($data['phase']);
            if (!TaiserTownPhases::isCanonical($phase)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Phase must be one of: Phase 1, Phase 2, Phase 3 / New Balloting.',
                    'errors' => ['phase' => ['Invalid phase.']],
                ], 422);
            }
            $changes['phase'] = $phase;
        }

        if (array_key_exists('description', $data)) {
            $changes['description'] = $data['description'];
        }
        if (array_key_exists('sort_order', $data)) {
            $changes['sort_order'] = $data['sort_order'];
        }
        if (array_key_exists('is_active', $data)) {
            $changes['is_active'] = (bool) $data['is_active'];
        }

        if ($changes === []) {
            return response()->json(['success' => true, 'sector' => $sector]);
        }

        $before = $sector->only(['name', 'phase', 'description', 'sort_order', 'is_active']);
        $sector->fill($changes)->save();

        $this->writeAudit($request, 'sector.update', $sector->id, "Sector updated: {$sector->name}", [
            'entity_type' => 'sector',
            'entity_id' => $sector->id,
            'metadata' => ['before' => $before, 'after' => $sector->only(array_keys($changes))],
        ]);

        return response()->json(['success' => true, 'sector' => $sector->fresh()]);
    }

    /** Case/prefix-insensitive duplicate guard ("70-D" === "Sector 70-D"). */
    private function sectorNameExists(string $name, ?string $excludeId = null): bool
    {
        $needle = TaiserTownPhases::normalizeSectorName($name);
        if ($needle === '') {
            return false;
        }

        return Sector::query()
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->get(['id', 'name'])
            ->contains(fn (Sector $s) => TaiserTownPhases::normalizeSectorName($s->name) === $needle);
    }

    public function storeBlock(Request $request)
    {
        $this->requirePermission($request, 'properties.approve');

        $request->validate([
            'sector_id' => 'required|string|exists:sectors,id',
            'name' => 'required|string|max:100',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ]);

        $slug = Str::slug($request->name) ?: 'block-' . bin2hex(random_bytes(3));

        $block = Block::create([
            'id' => 'blk_' . bin2hex(random_bytes(8)),
            'sector_id' => $request->sector_id,
            'name' => $request->name,
            'slug' => $slug,
            'sort_order' => $request->get('sort_order', 0),
        ]);

        $this->writeAudit($request, 'block.create', $block->id, "Block created: {$block->name}", [
            'entity_type' => 'block',
            'entity_id' => $block->id,
        ]);

        return response()->json(['success' => true, 'block' => $block], 201);
    }

    public function storeCategory(Request $request)
    {
        $this->requirePermission($request, 'properties.approve');

        $request->validate([
            'key' => 'required|string|max:60|unique:property_categories,key',
            'name' => 'required|string|max:100',
            'group' => 'required|in:residential,commercial,rent',
            'icon' => 'nullable|string|max:60',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ]);

        $category = PropertyCategory::create($request->only(['key', 'name', 'group', 'icon', 'sort_order']));

        $this->writeAudit($request, 'category.create', $category->key, "Category created: {$category->name}", [
            'entity_type' => 'property_category',
            'entity_id' => (string) $category->id,
        ]);

        return response()->json(['success' => true, 'category' => $category], 201);
    }
}
