<?php

namespace App\Filament\Resources\AnalizEkibiResource\Pages;

use App\Filament\Resources\AnalizEkibiResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateAnalizEkibi extends CreateRecord
{
    protected static string $resource = AnalizEkibiResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['role'] = User::ROLE_ANALIZ_EKIBI;
        $data['include_in_performance_charts'] = false;
        $data['vice_mayor_id'] = null;
        $data['is_active'] = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;

        return $data;
    }
}
