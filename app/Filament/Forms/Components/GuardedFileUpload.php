<?php

namespace App\Filament\Forms\Components;

use App\Support\FreshUploads;
use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Arr;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Upload field that never trusts a path sent by the browser. Filament passes a text value through
 * unchanged, as "the path of a file that already exists", so without this a tampered request could
 * attach or serve any file of the private disk, or make a failure handler delete it.
 *
 * A text entry is valid only if it is a value already saved (savedPaths(), for a field that edits a
 * record or a setting); a file uploaded in this request is always valid. Anything else is a validation
 * error, and is dropped from the state as a second barrier.
 */
class GuardedFileUpload extends FileUpload
{
    /** @var Closure(BaseFileUpload): (string|array<array-key, string>|null)|null */
    protected ?Closure $savedPaths = null;

    /**
     * @param  Closure(BaseFileUpload): (string|array<array-key, string>|null)|null  $callback  the path(s) already saved
     */
    public function savedPaths(?Closure $callback): static
    {
        $this->savedPaths = $callback;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getSavedPaths(): array
    {
        $saved = $this->savedPaths ? ($this->savedPaths)($this) : null;

        return array_values(array_filter(Arr::wrap($saved), is_string(...)));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->saveUploadedFileUsing(function (BaseFileUpload $component, TemporaryUploadedFile $file): ?string {
            $path = $component->saveUploadedFile($file);

            if ($path !== null) {
                app(FreshUploads::class)->remember($path);
            }

            return $path;
        });

        // The preview of a stored file (name, size, signed URL) is asked from the browser for each path of the
        // state, before any validation: only a value already saved is shown, never a path sent by the browser.
        $this->getUploadedFileUsing(function (BaseFileUpload $component, string $file, string|array|null $storedFileNames): ?array {
            if (! in_array($file, $this->getSavedPaths(), true)) {
                return null;
            }

            return $component->getUploadedFile($file, $storedFileNames);
        });

        $this->beforeStateDehydrated(function (BaseFileUpload $component): void {
            if ($component->isDisabled()) {
                return;
            }

            $component->saveUploadedFiles();

            $saved = $this->getSavedPaths();
            $fresh = app(FreshUploads::class);

            $component->rawState(array_filter(
                Arr::wrap($component->getRawState()),
                fn (mixed $path): bool => is_string($path) && ($fresh->has($path) || in_array($path, $saved, true)),
            ));
        }, shouldUpdateValidatedStateAfter: true);
    }

    /**
     * Filament applies the rules added with rule() to uploaded files only: this one looks at the text entries.
     *
     * @return array<mixed>
     */
    public function getValidationRules(): array
    {
        $rules = parent::getValidationRules();

        $rules[] = function (string $attribute, mixed $value, Closure $fail): void {
            $saved = $this->getSavedPaths();

            foreach (Arr::wrap($value) as $entry) {
                if (is_string($entry) && ! in_array($entry, $saved, true)) {
                    $fail(__('validation.uploaded_path_invalid'));

                    return;
                }
            }
        };

        return $rules;
    }
}
