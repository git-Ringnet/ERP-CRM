<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Phòng ban / Team của module Giao việc (cây: team là đơn vị con của phòng ban).
 */
class Department extends Model
{
    protected $fillable = ['parent_id', 'name', 'code', 'sort_order', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static ?Collection $treeCache = null;

    protected static function booted(): void
    {
        static::saved(fn () => static::$treeCache = null);
        static::deleted(fn () => static::$treeCache = null);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function leaders(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'department_leaders')->withTimestamps();
    }

    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'org_department_id');
    }

    /** Toàn bộ đơn vị (cache trong request) */
    public static function allCached(): Collection
    {
        return static::$treeCache ??= static::orderBy('sort_order')->orderBy('name')->get();
    }

    public static function flushCache(): void
    {
        static::$treeCache = null;
    }

    /**
     * Id các đơn vị con cháu (gồm cả chính nó) của các đơn vị truyền vào.
     */
    public static function subtreeIds(iterable $ids): array
    {
        $all = static::allCached()->groupBy('parent_id');
        $result = [];
        $stack = collect($ids)->map(fn ($id) => (int) $id)->all();
        while ($stack) {
            $id = array_pop($stack);
            if (isset($result[$id])) {
                continue;
            }
            $result[$id] = true;
            foreach ($all->get($id, collect()) as $child) {
                $stack[] = (int) $child->id;
            }
        }

        return array_keys($result);
    }

    /** Id chính nó và các đơn vị cha */
    public static function ancestorIds(?int $id): array
    {
        $byId = static::allCached()->keyBy('id');
        $result = [];
        while ($id && !in_array($id, $result, true) && $byId->has($id)) {
            $result[] = $id;
            $id = $byId[$id]->parent_id ? (int) $byId[$id]->parent_id : null;
        }

        return $result;
    }

    /** Tên đầy đủ: Phòng ban › Team */
    public function getFullNameAttribute(): string
    {
        $byId = static::allCached()->keyBy('id');
        $names = [];
        foreach (array_reverse(static::ancestorIds((int) $this->id)) as $id) {
            $names[] = $byId[$id]->name ?? '';
        }

        return implode(' › ', array_filter($names)) ?: $this->name;
    }

    /** Danh sách phẳng theo thứ tự cây, kèm độ sâu (để hiển thị select / bảng) */
    public static function flatTree(bool $activeOnly = false): Collection
    {
        $all = static::allCached()->when($activeOnly, fn ($c) => $c->where('is_active', true));
        $byParent = $all->groupBy(fn ($d) => (int) $d->parent_id);
        $ids = $all->pluck('id')->map(fn ($id) => (int) $id)->all();
        $out = collect();
        $walk = function ($parentId, $depth) use (&$walk, $byParent, $out) {
            foreach ($byParent->get($parentId, collect()) as $d) {
                $d->depth = $depth;
                $out->push($d);
                $walk((int) $d->id, $depth + 1);
            }
        };
        $walk(0, 0);
        // Đơn vị có cha đã bị ẩn / không tồn tại vẫn hiện ở gốc
        foreach ($all as $d) {
            if (!$out->contains('id', $d->id) && !in_array((int) $d->parent_id, $ids, true)) {
                $d->depth = 0;
                $out->push($d);
                $walk((int) $d->id, 1);
            }
        }

        return $out;
    }
}
