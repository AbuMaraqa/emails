<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\Route;
use Modules\Core\Interfaces\SidebarItemsInterface;

class SidebarItem implements SidebarItemsInterface
{
    protected string $title;

    protected string $icon;

    protected ?string $route = null;

    protected ?array $permissions = [];

    protected ?string $badge = null;

    protected int $sort = 0;

    /** The heading the entry sits under in the sidebar ("Directory", "Mail"); null for none. */
    protected ?string $section = null;

    /** Hidden from whoever holds one of these (a page for one role that another role does not need). */
    protected array $unless = [];

    /** Shown only while it holds (a module's feature turned on in the settings); null: always. */
    protected ?\Closure $when = null;

    /**
     * Shows the item only while the check holds.
     *
     * @param  \Closure(): bool  $visible
     */
    public function when(\Closure $visible): static
    {
        $this->when = $visible;

        return $this;
    }

    public function section(string $section): static
    {
        $this->section = $section;

        return $this;
    }

    public function __construct(
        string $title,
        string $icon,
        array $permissions,
        string $route,
        int $sort = 1000
    ) {
        $this->title = $title;
        $this->icon = $icon;
        $this->permissions = $permissions;
        $this->route = $route;
        $this->sort = $sort;
        //        $this->isActive();
    }

    /**
     * Hides the item from users who hold any of these permissions.
     */
    public function unlessCan(string ...$permissions): static
    {
        $this->unless = $permissions;

        return $this;
    }

    public function permissions(array $permissions)
    {
        $this->permissions = $permissions;

        return $this;
    }

    public function isActive()
    {
        return request()->routeIs($this->route);
    }

    public function route(string $route)
    {
        $this->route = route($route);

        return $this;
    }

    public function canSee()
    {
        if (! Route::has($this->route)) {
            return false;
        }
        if ($this->when !== null && ! ($this->when)()) {
            return false;
        }
        foreach ($this->unless as $perm) {
            if (auth()->check() && auth()->user()->can($perm)) {
                return false;
            }
        }
        if (empty($this->permissions)) {
            return true;
        }
        foreach ($this->permissions as $perm) {
            if (! auth()->check() || ! auth()->user()->can($perm)) {
                return false;
            }
        }

        return true;
    }

    public function toArray()
    {
        return [
            'title' => $this->title,
            'type' => 'item',
            'icon' => $this->icon,
            'route' => $this->route,
            'permissions' => $this->permissions,
            'badge' => $this->badge,
            'sort' => $this->sort,
            'section' => $this->section,
        ];
    }
}
