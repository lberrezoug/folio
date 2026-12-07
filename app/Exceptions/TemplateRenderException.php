<?php

namespace App\Exceptions;

use RuntimeException;
use Twig\Error\Error;
use Twig\Error\RuntimeError;
use Twig\Sandbox\SecurityError;

/**
 * Template that cannot be rendered. The message, in French, is shown as is.
 */
class TemplateRenderException extends RuntimeException
{
    public static function forTwig(Error $e): self
    {
        $line = $e->getTemplateLine() > 0 ? __('errors.template.at_line', ['line' => $e->getTemplateLine()]) : '';

        return match (true) {
            $e instanceof SecurityError => new self(__('errors.template.forbidden', ['line' => $line, 'message' => $e->getRawMessage()])),
            $e instanceof RuntimeError && str_contains($e->getRawMessage(), 'does not exist') => new self(__('errors.template.unknown_variable', ['line' => $line])),
            default => new self(__('errors.template.error', ['line' => $line, 'message' => $e->getRawMessage()])),
        };
    }

    public static function invalidBlocks(string $reason): self
    {
        return new self(__('errors.template.invalid_blocks', ['reason' => $reason]));
    }

    public static function missing(string $key): self
    {
        return new self(__('errors.template.missing', ['key' => $key]));
    }

    public static function plainContextRequired(string $path): self
    {
        return new self(__('errors.template.plain_context_required', ['path' => $path]));
    }
}
