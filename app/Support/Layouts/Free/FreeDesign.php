<?php

namespace App\Support\Layouts\Free;

use App\Enums\PdfFont;
use JsonSerializable;

/**
 * Validated content of a "free" document layout: margins and elements placed on one A4 page.
 * Built only through from()/tryFrom(), which refuse anything outside the closed schema, so a
 * stored design can never carry HTML, CSS or an unknown field. Required elements (number,
 * totals, line table, legal mentions) cannot be left out.
 */
final readonly class FreeDesign implements JsonSerializable
{
    public const VERSION = 1;

    public const PAGE_WIDTH = 210.0;

    public const PAGE_HEIGHT = 297.0;

    public const MAX_ELEMENTS = 60;

    public const TEXT_MAX_LENGTH = 500;

    public const MAX_MARGIN = 40.0;

    private const MARGIN_SIDES = ['top', 'right', 'bottom', 'left'];

    private const BOX_KEYS = ['id', 'type', 'x', 'y', 'w', 'h', 'style'];

    private const STYLE_KEYS = ['font', 'size', 'bold', 'italic', 'align', 'color', 'fill', 'border_color', 'border_width', 'line_height'];

    /**
     * @param  array{top: float, right: float, bottom: float, left: float}  $margins
     * @param  list<FreeElement>  $elements
     */
    public function __construct(public array $margins, public array $elements) {}

    /**
     * @throws InvalidFreeDesign
     */
    public static function from(mixed $data): self
    {
        [$design, $errors] = self::parse($data);

        if ($design === null) {
            throw new InvalidFreeDesign($errors);
        }

        return $design;
    }

    public static function tryFrom(mixed $data): ?self
    {
        return self::parse($data)[0];
    }

    /**
     * @return list<string> every problem found, empty when the design is valid
     */
    public static function errors(mixed $data): array
    {
        return self::parse($data)[1];
    }

    /**
     * @return array{version: int, margins: array{top: float, right: float, bottom: float, left: float}, elements: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'margins' => $this->margins,
            'elements' => array_map(fn (FreeElement $element): array => $element->toArray(), $this->elements),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @return array{0: ?self, 1: list<string>}
     */
    private static function parse(mixed $data): array
    {
        $errors = [];

        if (! is_array($data)) {
            return [null, ['design: must be an object']];
        }

        self::unknownKeys($data, ['version', 'margins', 'elements'], '', $errors);

        if (($data['version'] ?? null) !== self::VERSION) {
            $errors[] = 'version: must be '.self::VERSION;
        }

        $margins = self::margins($data['margins'] ?? null, $errors);
        $elements = [];

        if (! is_array($data['elements'] ?? null) || ! array_is_list($data['elements'])) {
            $errors[] = 'elements: must be a list';
        } elseif (count($data['elements']) > self::MAX_ELEMENTS) {
            $errors[] = 'elements: at most '.self::MAX_ELEMENTS.' elements';
        } else {
            $ids = [];

            foreach ($data['elements'] as $index => $raw) {
                $element = self::element($raw, "elements.{$index}", $errors);

                if ($element === null) {
                    continue;
                }

                if (isset($ids[$element->id])) {
                    $errors[] = "elements.{$index}.id: already used";
                }

                $ids[$element->id] = true;
                $elements[] = $element;
            }

            self::requiredElements($elements, $errors);
        }

        if ($errors !== [] || $margins === null) {
            return [null, $errors];
        }

        return [new self($margins, $elements), []];
    }

    /**
     * @param  list<string>  $errors
     * @return array{top: float, right: float, bottom: float, left: float}|null
     */
    private static function margins(mixed $raw, array &$errors): ?array
    {
        if (! is_array($raw)) {
            $errors[] = 'margins: must be an object';

            return null;
        }

        self::unknownKeys($raw, self::MARGIN_SIDES, 'margins', $errors);
        $margins = [];

        foreach (self::MARGIN_SIDES as $side) {
            $margins[$side] = self::number($raw[$side] ?? null, 0.0, self::MAX_MARGIN, "margins.{$side}", $errors);
        }

        if (in_array(null, $margins, true)) {
            return null;
        }

        /** @var array{top: float, right: float, bottom: float, left: float} $margins */
        return $margins;
    }

    /**
     * @param  list<string>  $errors
     */
    private static function element(mixed $raw, string $path, array &$errors): ?FreeElement
    {
        if (! is_array($raw)) {
            $errors[] = "{$path}: must be an object";

            return null;
        }

        $before = count($errors);
        $type = is_string($raw['type'] ?? null) ? FreeElementType::tryFrom($raw['type']) : null;

        if ($type === null) {
            $errors[] = "{$path}.type: unknown type";

            return null;
        }

        self::unknownKeys($raw, [...self::BOX_KEYS, ...$type->extraKeys()], $path, $errors);

        $id = $raw['id'] ?? null;

        if (! is_string($id) || preg_match('/^[a-z0-9_-]{1,32}\z/', $id) !== 1) {
            $errors[] = "{$path}.id: 1 to 32 characters among a-z, 0-9, _ and -";
            $id = '';
        }

        $isLine = $type === FreeElementType::Line;
        $x = self::number($raw['x'] ?? null, 0.0, self::PAGE_WIDTH, "{$path}.x", $errors);
        $y = self::number($raw['y'] ?? null, 0.0, self::PAGE_HEIGHT, "{$path}.y", $errors);
        $w = self::number($raw['w'] ?? null, $isLine ? 0.0 : 0.1, self::PAGE_WIDTH, "{$path}.w", $errors);
        $h = self::number($raw['h'] ?? null, $isLine ? 0.0 : 0.1, self::PAGE_HEIGHT, "{$path}.h", $errors);

        if ($x !== null && $y !== null && $w !== null && $h !== null) {
            if ($x + $w > self::PAGE_WIDTH + 0.001 || $y + $h > self::PAGE_HEIGHT + 0.001) {
                $errors[] = "{$path}: box leaves the page";
            }

            if ($isLine && (($w > 0.0) === ($h > 0.0))) {
                $errors[] = "{$path}: a line is either horizontal (h = 0) or vertical (w = 0)";
            }
        }

        $style = self::style($raw['style'] ?? [], "{$path}.style", $errors);

        if ($isLine && $style !== null && $style->borderWidth < 0.1) {
            $errors[] = "{$path}.style.border_width: a line needs at least 0.1 mm";
        }

        $text = null;
        $field = null;

        if ($type === FreeElementType::Text) {
            $text = $raw['text'] ?? '';

            if (! is_string($text) || mb_strlen($text) > self::TEXT_MAX_LENGTH || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) === 1
                || ! mb_check_encoding($text, 'UTF-8')) {
                $errors[] = "{$path}.text: at most ".self::TEXT_MAX_LENGTH.' characters of plain text';
                $text = null;
            }
        }

        if ($type === FreeElementType::Field) {
            $field = is_string($raw['field'] ?? null) ? FreeField::tryFrom($raw['field']) : null;

            if ($field === null) {
                $errors[] = "{$path}.field: unknown field";
            }
        }

        $lineNumbers = $raw['line_numbers'] ?? true;

        if (! is_bool($lineNumbers)) {
            $errors[] = "{$path}.line_numbers: must be true or false";
            $lineNumbers = true;
        }

        if (count($errors) > $before || $x === null || $y === null || $w === null || $h === null || $style === null) {
            return null;
        }

        return new FreeElement($id, $type, $x, $y, $w, $h, $style, $text, $field, $lineNumbers);
    }

    /**
     * @param  list<string>  $errors
     */
    private static function style(mixed $raw, string $path, array &$errors): ?FreeStyle
    {
        if (! is_array($raw)) {
            $errors[] = "{$path}: must be an object";

            return null;
        }

        $before = count($errors);
        self::unknownKeys($raw, self::STYLE_KEYS, $path, $errors);
        $default = new FreeStyle;

        $font = null;

        if (($raw['font'] ?? null) !== null) {
            $font = is_string($raw['font']) ? PdfFont::tryFrom($raw['font']) : null;

            if ($font === null) {
                $errors[] = "{$path}.font: unknown font";
            }
        }

        $align = $raw['align'] ?? $default->align;

        if (! is_string($align) || ! in_array($align, FreeStyle::ALIGNMENTS, true)) {
            $errors[] = "{$path}.align: left, center or right";
            $align = $default->align;
        }

        $bold = self::flag($raw, 'bold', $default->bold, $path, $errors);
        $italic = self::flag($raw, 'italic', $default->italic, $path, $errors);
        $size = array_key_exists('size', $raw) ? self::number($raw['size'], FreeStyle::MIN_SIZE, FreeStyle::MAX_SIZE, "{$path}.size", $errors) : $default->size;
        $border = array_key_exists('border_width', $raw) ? self::number($raw['border_width'], 0.0, FreeStyle::MAX_BORDER, "{$path}.border_width", $errors) : $default->borderWidth;
        $lineHeight = array_key_exists('line_height', $raw) ? self::number($raw['line_height'], FreeStyle::MIN_LINE_HEIGHT, FreeStyle::MAX_LINE_HEIGHT, "{$path}.line_height", $errors) : $default->lineHeight;
        $color = self::color($raw['color'] ?? null, "{$path}.color", $errors);
        $fill = self::color($raw['fill'] ?? null, "{$path}.fill", $errors);
        $borderColor = self::color($raw['border_color'] ?? null, "{$path}.border_color", $errors);

        if (count($errors) > $before || $size === null || $border === null || $lineHeight === null) {
            return null;
        }

        return new FreeStyle($font, $size, $bold, $italic, $align, $color, $fill, $borderColor, $border, $lineHeight);
    }

    /**
     * @param  list<FreeElement>  $elements
     * @param  list<string>  $errors
     */
    private static function requiredElements(array $elements, array &$errors): void
    {
        foreach (FreeElementType::cases() as $type) {
            if (! $type->isUnique()) {
                continue;
            }

            $count = count(array_filter($elements, fn (FreeElement $e): bool => $e->type === $type));

            if ($count !== 1) {
                $errors[] = "elements: exactly one '{$type->value}' element is required";
            }
        }

        foreach (FreeField::requiredFields() as $field) {
            if (array_filter($elements, fn (FreeElement $e): bool => $e->field === $field) === []) {
                $errors[] = "elements: a '{$field->value}' field is required";
            }
        }
    }

    /**
     * Number (not a numeric string, not a boolean) in range, rounded to a hundredth.
     *
     * @param  list<string>  $errors
     */
    private static function number(mixed $value, float $min, float $max, string $path, array &$errors): ?float
    {
        if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value) || $value < $min || $value > $max) {
            $errors[] = "{$path}: a number from {$min} to {$max}";

            return null;
        }

        return round((float) $value, 2);
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @param  list<string>  $errors
     */
    private static function flag(array $raw, string $key, bool $default, string $path, array &$errors): bool
    {
        $value = $raw[$key] ?? $default;

        if (! is_bool($value)) {
            $errors[] = "{$path}.{$key}: must be true or false";

            return $default;
        }

        return $value;
    }

    /**
     * #rrggbb, "accent" (primary color of the identity) or null.
     *
     * @param  list<string>  $errors
     */
    private static function color(mixed $value, string $path, array &$errors): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || ($value !== 'accent' && preg_match('/^#[0-9a-fA-F]{6}\z/', $value) !== 1)) {
            $errors[] = "{$path}: #rrggbb or accent";

            return null;
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $allowed
     * @param  list<string>  $errors
     */
    private static function unknownKeys(array $data, array $allowed, string $path, array &$errors): void
    {
        foreach (array_keys($data) as $key) {
            if (! in_array($key, $allowed, true)) {
                $errors[] = ($path === '' ? '' : $path.': ')."unknown key '".(is_string($key) ? mb_substr($key, 0, 40) : (string) $key)."'";
            }
        }
    }
}
