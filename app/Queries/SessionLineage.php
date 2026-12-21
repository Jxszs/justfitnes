<?php

namespace App\Queries;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class SessionLineage
{
    /** @return Collection<int, stdClass> */
    public function templates(int $owner): Collection
    {
        return DB::table('session_templates as t')->join('routine_versions as v', 'v.id', '=', 't.routine_version_id')
            ->join('routines as r', 'r.id', '=', 'v.routine_id')
            ->where('t.user_id', $owner)->where('v.user_id', $owner)->where('r.user_id', $owner)
            ->get(['t.id', 't.name', 't.order_index', 'v.id as version', 'v.source_version_id', 'v.routine_id', 'r.name as routine'])
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, stdClass>  $templates
     * @return array<int, list<int>>
     */
    public function chains(Collection $templates): array
    {
        $positions = $templates->keyBy(fn ($template) => $template->version.':'.$template->order_index);
        $chains = [];
        foreach ($templates as $id => $template) {
            $ids = [$id];
            while ($template->source_version_id !== null) {
                $parent = $positions->get($template->source_version_id.':'.$template->order_index);
                if (! $parent || $parent->routine_id !== $template->routine_id || $parent->name !== $template->name
                    || in_array($parent->id, $ids, true)) {
                    break;
                }
                $ids[] = (int) $parent->id;
                $template = $parent;
            }
            $chains[$id] = $ids;
        }

        return $chains;
    }
}
