<?php

namespace Modules\Publishing\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\HierarchyGuard;

final class SaveMenuAndItems
{
    public function __construct(
        private readonly HierarchyGuard $guard,
        private readonly AuditTrail $audit,
    ) {}

    public function ensureMenu(Organization $organization, Membership $actor, int $siteId, int $localeId, string $placement): Menu
    {
        if (! Site::query()->where('organization_id', $organization->id)->whereKey($siteId)->exists()) {
            throw ValidationException::withMessages(['site_id' => 'Site must belong to this organisation.']);
        }
        if (! Locale::query()->where('organization_id', $organization->id)->whereKey($localeId)->exists()) {
            throw ValidationException::withMessages(['locale_id' => 'Locale must belong to this organisation.']);
        }

        $menu = Menu::query()->firstOrCreate([
            'organization_id' => $organization->id,
            'site_id' => $siteId,
            'locale_id' => $localeId,
            'placement' => trim($placement),
        ]);

        $this->audit->record($organization, $actor, 'menu.ensured', 'menu', $menu->id, [
            'placement' => $menu->placement,
        ]);

        return $menu;
    }

    /**
     * @param array{
     *   label: string,
     *   parent_id?: int|null,
     *   icon?: string|null,
     *   route_id?: int|null,
     *   external_url?: string|null
     * } $data
     */
    public function addItem(Organization $organization, Membership $actor, Menu $menu, array $data): MenuItem
    {
        if ($menu->organization_id !== $organization->id) {
            abort(404);
        }

        $routeId = $data['route_id'] ?? null;
        $externalUrl = isset($data['external_url']) && trim($data['external_url']) !== '' ? trim($data['external_url']) : null;

        if ($routeId !== null && $externalUrl !== null) {
            throw ValidationException::withMessages(['external_url' => 'Choose either an internal route or an external URL, not both.']);
        }

        if ($routeId !== null && ! PageRoute::query()->where('organization_id', $organization->id)->whereKey($routeId)->exists()) {
            throw ValidationException::withMessages(['route_id' => 'Route must belong to this organisation.']);
        }

        $parentId = $data['parent_id'] ?? null;
        if ($parentId !== null) {
            if (! MenuItem::query()->where('organization_id', $organization->id)->where('menu_id', $menu->id)->whereKey($parentId)->exists()) {
                throw ValidationException::withMessages(['parent_id' => 'Parent menu item must belong to the same menu.']);
            }
            if ($this->guard->menuItemParentCreatesCycle($organization, null, $parentId)) {
                throw ValidationException::withMessages(['parent_id' => 'Parent menu item creates a cycle.']);
            }
        }

        $maxPosition = MenuItem::query()
            ->where('organization_id', $organization->id)
            ->where('menu_id', $menu->id)
            ->where('parent_id', $parentId)
            ->max('position');

        $position = is_numeric($maxPosition) ? ((int) $maxPosition) + 1 : 0;

        $item = MenuItem::create([
            'organization_id' => $organization->id,
            'menu_id' => $menu->id,
            'parent_id' => $parentId,
            'label' => trim($data['label']),
            'position' => $position,
            'icon' => isset($data['icon']) && trim($data['icon']) !== '' ? trim($data['icon']) : null,
            'route_id' => $routeId,
            'external_url' => $externalUrl,
        ]);

        $this->audit->record($organization, $actor, 'menu_item.created', 'menu_item', $item->id, [
            'menu_id' => $menu->id,
            'label' => $item->label,
        ]);

        return $item;
    }
}
