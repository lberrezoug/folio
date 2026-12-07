<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TaskStatus: string implements HasColor, HasLabel
{
    case Todo = 'todo';
    case Doing = 'doing';
    case Done = 'done';

    public function getLabel(): string
    {
        return match ($this) {
            self::Todo => __('enums.task_status.todo'),
            self::Doing => __('enums.task_status.doing'),
            self::Done => __('enums.task_status.done'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Todo => 'gray',
            self::Doing => 'info',
            self::Done => 'success',
        };
    }
}
