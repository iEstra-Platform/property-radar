<?php

namespace App\Modules\CondoRadar\Application;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PublicDevelopments
{
    public static function ids(): Builder
    {
        return DB::table('condo_developments as visible_development')
            ->join('condo_developers as visible_developer', 'visible_developer.id', '=', 'visible_development.developer_id')
            ->join('condo_sources as visible_source', 'visible_source.id', '=', 'visible_development.status_source_id')
            ->where('visible_development.is_published', true)
            ->where('visible_developer.status', 'active')
            ->where('visible_source.active', true)
            ->whereRaw('length(trim(visible_source.reuse_authorization)) > 0')
            ->select('visible_development.id');
    }
}
