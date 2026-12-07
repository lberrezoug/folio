<?php

use App\Casts\AsBigDecimal;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    $this->cast = new AsBigDecimal;
    $this->model = new class extends Model {};
});

it('reads a decimal string as a BigDecimal with two decimals', function () {
    $value = $this->cast->get($this->model, 'amount', '150000.5', []);

    expect($value)->toBeInstanceOf(BigDecimal::class)
        ->and((string) $value)->toBe('150000.50');
});

it('reads null as null', function () {
    expect($this->cast->get($this->model, 'amount', null, []))->toBeNull();
});

it('writes a BigDecimal, a string or an integer with two decimals', function (mixed $input, string $stored) {
    expect($this->cast->set($this->model, 'amount', $input, []))->toBe($stored);
})->with([
    'BigDecimal' => [BigDecimal::of('99.9'), '99.90'],
    'string' => ['5000000', '5000000.00'],
    'integer' => [1500, '1500.00'],
]);

it('writes an empty string as null', function () {
    expect($this->cast->set($this->model, 'amount', '', []))->toBeNull();
});

it('refuses a float', function () {
    $this->cast->set($this->model, 'amount', 0.1, []);
})->throws(InvalidArgumentException::class);

it('refuses an amount with more than two decimals instead of rounding it', function () {
    $this->cast->set($this->model, 'amount', '10.005', []);
})->throws(RoundingNecessaryException::class);

it('compares two amounts by value, whatever format the database returns', function (mixed $first, mixed $second, bool $equal) {
    expect($this->cast->compare($this->model, 'amount', $first, $second))->toBe($equal);
})->with([
    'SQLite integer and string' => [1000, '1000.00', true],
    'SQLite float and string' => [1000.5, '1000.50', true],
    'two equal strings' => ['12.30', '12.3', true],
    'different amounts' => ['1000.00', '1000.01', false],
    'null and null' => [null, null, true],
    'null and zero' => [null, '0.00', false],
]);

it('serializes to a string for forms and JSON', function () {
    expect($this->cast->serialize($this->model, 'amount', BigDecimal::of('12.30'), []))->toBe('12.30');
});
