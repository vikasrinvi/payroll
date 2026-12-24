<?php

namespace App\Services;

use InvalidArgumentException;

class PayrollFormulaService
{
    private array $functions = ['min', 'max', 'round', 'iflte', 'ifgte', 'ifgt', 'iflt', 'ifeq'];

    /** "gross * 2%" -> "gross * (2/100)". Percent and decimal (gross * 0.02) both work. */
    public function normalize(?string $formula): string
    {
        return preg_replace('/(\d+(?:\.\d+)?)\s*%/', '($1/100)', trim((string) $formula));
    }

    /**
     * Problem with a formula, in plain words (null = fine): unknown words, % without a number, typing mistakes.
     * Checked with the given variable names only, so it never touches real salary data.
     */
    public function problem(?string $formula, array $variableNames): ?string
    {
        $formula = trim((string) $formula);
        if ($formula === '') {
            return __('messages.component.formula_empty');
        }
        preg_match_all('/\b[a-zA-Z_][a-zA-Z0-9_]*\b/', $this->normalize($formula), $words);
        $unknown = array_values(array_unique(array_diff($words[0], $variableNames, $this->functions)));
        if ($unknown) {
            return __('messages.component.formula_unknown', ['words' => implode(', ', $unknown)]);
        }
        if (preg_match('/(^|[^\d.\s])\s*%/', $formula)) {
            return __('messages.component.formula_percent');
        }
        try {
            $this->evaluate($formula, array_fill_keys($variableNames, 1000));
        } catch (\Throwable $exception) {
            return __('messages.component.formula_invalid');
        }

        return null;
    }

    public function evaluate(?string $formula, array $variables): float
    {
        $formula = $this->normalize($formula);

        if ($formula === '') {
            return 0.0;
        }

        $expression = preg_replace_callback('/\b[a-zA-Z_][a-zA-Z0-9_]*\b/', function ($match) use ($variables) {
            $name = $match[0];

            if (in_array($name, $this->functions, true)) {
                return $name;
            }

            if (! array_key_exists($name, $variables)) {
                throw new InvalidArgumentException("Unknown payroll formula variable: {$name}");
            }

            return (string) ((float) $variables[$name]);
        }, $formula);

        if (! preg_match('/^[0-9+\-*\/().,\sA-Za-z_]+$/', $expression)) {
            throw new InvalidArgumentException('Payroll formula contains unsupported characters.');
        }

        $expression = preg_replace('/\b(iflte|ifgte|ifgt|iflt|ifeq)\s*\(/', '$this->$1(', $expression);

        try {
            $value = eval('return ' . $expression . ';');
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('Payroll formula could not be calculated.');
        }

        return round((float) $value, 2);
    }

    /**
     * @param  float|int  $left
     * @param  float|int  $right
     * @param  float|int  $yes
     * @param  float|int  $no
     */
    private function iflte($left, $right, $yes, $no)
    {
        return $left <= $right ? $yes : $no;
    }

    /**
     * @param  float|int  $left
     * @param  float|int  $right
     * @param  float|int  $yes
     * @param  float|int  $no
     */
    private function ifgte($left, $right, $yes, $no)
    {
        return $left >= $right ? $yes : $no;
    }

    /**
     * @param  float|int  $left
     * @param  float|int  $right
     * @param  float|int  $yes
     * @param  float|int  $no
     */
    private function ifgt($left, $right, $yes, $no)
    {
        return $left > $right ? $yes : $no;
    }

    /**
     * @param  float|int  $left
     * @param  float|int  $right
     * @param  float|int  $yes
     * @param  float|int  $no
     */
    private function iflt($left, $right, $yes, $no)
    {
        return $left < $right ? $yes : $no;
    }

    /**
     * @param  float|int  $left
     * @param  float|int  $right
     * @param  float|int  $yes
     * @param  float|int  $no
     */
    private function ifeq($left, $right, $yes, $no)
    {
        return (float) $left === (float) $right ? $yes : $no;
    }
}
