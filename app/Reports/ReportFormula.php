<?php

namespace App\Reports;

/**
 * A column the user makes from other columns, as in Excel: [Net Pay] - [PF Employee], [Basic] * 12%,
 * ([PF Employee] / [Gross]) * 100. Only numbers, [column names], + - * / ( ) and % (12% = 0.12):
 * it is read here, never run as code. A division by zero gives a blank cell.
 */
class ReportFormula
{
    private string $text;
    private int $at = 0;
    /** @var array<string, string> column name (lower case) => column key */
    private array $names;

    private function __construct(string $text, array $names)
    {
        $this->text = $text;
        $this->names = $names;
    }

    /**
     * The formula as a tree of ['n', number] / ['r', key] / ['neg', node] / ['pct', node] / ['op', '+', left, right].
     *
     * @param  array<string, string>  $names  column name => column key; any letter case
     *
     * @throws \InvalidArgumentException in plain words when the formula cannot be read
     */
    public static function parse(string $text, array $names): array
    {
        $lower = [];
        foreach ($names as $name => $key) {
            $lower[self::nameKey($name)] = $key;
        }
        $parser = new self($text, $lower);
        $tree = $parser->sum();
        $parser->space();
        if ($parser->at < strlen($parser->text)) {
            throw new \InvalidArgumentException(__('reports.formula.unexpected', ['text' => mb_substr(substr($parser->text, $parser->at), 0, 15)]));
        }

        return $tree;
    }

    /**
     * The formula's value for one row (or for the totals), rounded to 2 decimals; null when it divides by zero.
     *
     * @param  array<string, mixed>  $values
     */
    public static function evaluate(array $tree, array $values): ?float
    {
        $value = self::value($tree, $values);

        return $value === null ? null : round($value, 2);
    }

    /** Keys of the columns the formula uses. */
    public static function references(array $tree): array
    {
        switch ($tree[0]) {
            case 'r':
                return [$tree[1]];
            case 'neg':
            case 'pct':
                return self::references($tree[1]);
            case 'op':
                return array_values(array_unique(array_merge(self::references($tree[2]), self::references($tree[3]))));
        }

        return [];
    }

    /** "Net  pay" and "net pay" are the same column. */
    public static function nameKey(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    private static function value(array $tree, array $values): ?float
    {
        switch ($tree[0]) {
            case 'n':
                return $tree[1];
            case 'r':
                $value = $values[$tree[1]] ?? null;

                return is_numeric($value) || is_bool($value) ? (float) $value : 0.0;
            case 'neg':
                $inner = self::value($tree[1], $values);

                return $inner === null ? null : -$inner;
            case 'pct':
                $inner = self::value($tree[1], $values);

                return $inner === null ? null : $inner / 100;
        }

        $left = self::value($tree[2], $values);
        $right = self::value($tree[3], $values);
        if ($left === null || $right === null) {
            return null;
        }
        switch ($tree[1]) {
            case '+':
                return $left + $right;
            case '-':
                return $left - $right;
            case '*':
                return $left * $right;
        }

        return abs($right) < 1e-9 ? null : $left / $right;
    }

    private function sum(): array
    {
        $tree = $this->product();
        while (($op = $this->operator(['+', '-'])) !== null) {
            $tree = ['op', $op, $tree, $this->product()];
        }

        return $tree;
    }

    private function product(): array
    {
        $tree = $this->sign();
        while (($op = $this->operator(['*', '/'])) !== null) {
            $tree = ['op', $op, $tree, $this->sign()];
        }

        return $tree;
    }

    private function sign(): array
    {
        $op = $this->operator(['+', '-']);
        if ($op !== null) {
            $inner = $this->sign();

            return $op === '-' ? ['neg', $inner] : $inner;
        }

        $tree = $this->primary();
        while ($this->peek() === '%') {
            $this->at++;
            $tree = ['pct', $tree];
        }

        return $tree;
    }

    private function primary(): array
    {
        $this->space();
        $rest = substr($this->text, $this->at);
        if ($rest === '' || $rest === false) {
            throw new \InvalidArgumentException(__('reports.formula.incomplete'));
        }

        if (preg_match('/^(\d+(?:\.\d+)?|\.\d+)/', $rest, $match)) {
            $this->at += strlen($match[1]);

            return ['n', (float) $match[1]];
        }

        if ($rest[0] === '(') {
            $this->at++;
            $tree = $this->sum();
            if ($this->peek() !== ')') {
                throw new \InvalidArgumentException(__('reports.formula.bracket'));
            }
            $this->at++;

            return $tree;
        }

        if ($rest[0] === '[') {
            $end = strpos($rest, ']');
            if ($end === false) {
                throw new \InvalidArgumentException(__('reports.formula.name_bracket'));
            }
            $name = substr($rest, 1, $end - 1);
            $key = $this->names[self::nameKey($name)] ?? null;
            if ($key === null) {
                throw new \InvalidArgumentException(__('reports.formula.unknown', ['name' => trim($name)]));
            }
            $this->at += $end + 1;

            return ['r', $key];
        }

        throw new \InvalidArgumentException(__('reports.formula.unexpected', ['text' => mb_substr($rest, 0, 15)]));
    }

    /** The next operator if it is one of $ops (× and ÷ count as * and /), moving past it. */
    private function operator(array $ops): ?string
    {
        $this->space();
        foreach (['×' => '*', '÷' => '/', '*' => '*', '/' => '/', '+' => '+', '-' => '-', '−' => '-'] as $symbol => $op) {
            if (in_array($op, $ops, true) && substr($this->text, $this->at, strlen($symbol)) === $symbol) {
                $this->at += strlen($symbol);

                return $op;
            }
        }

        return null;
    }

    private function peek(): string
    {
        $this->space();

        return (string) substr($this->text, $this->at, 1);
    }

    private function space(): void
    {
        while ($this->at < strlen($this->text) && ctype_space($this->text[$this->at])) {
            $this->at++;
        }
    }
}
