<?php

namespace App\Filament\Resources\Templates\Pages;

use App\Actions\Templates\SaveTemplate;
use App\Exceptions\TemplateRenderException;
use App\Filament\Resources\Templates\TemplateResource;
use App\Models\Template;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateTemplate extends CreateRecord
{
    protected static string $resource = TemplateResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveTemplate::class)->handle(new Template, $data, auth()->user());
        } catch (TemplateRenderException $e) {
            Notification::make()->danger()->title(__('templates.notifications.not_saved'))->body($e->getMessage())->send();

            throw new Halt;
        }
    }
}
