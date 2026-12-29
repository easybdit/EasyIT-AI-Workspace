<?php

namespace App\Services\Tools;

use InvalidArgumentException;

/** A safe arithmetic evaluator (no eval): numbers, + - * / and brackets. */
class Calculator
{
    public static function evaluate(string $expr): float
    {
        $tokens = preg_split('/\s*([\d.]+|[()+\-*\/])\s*/', $expr, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (! $tokens || preg_match('/[^\d.()+\-*\/\s]/', $expr)) {
            throw new InvalidArgumentException('Only numbers and + - * / ( ) are allowed.');
        }
        $pos = 0;
        $value = self::expr($tokens, $pos);
        if ($pos !== count($tokens)) {
            throw new InvalidArgumentException('The expression is not complete.');
        }

        return round($value, 10);
    }

    protected static function expr(array $t, int &$p): float
    {
        $v = self::term($t, $p);
        while (isset($t[$p]) && in_array($t[$p], ['+', '-'], true)) {
            $op = $t[$p++];
            $r = self::term($t, $p);
            $v = $op === '+' ? $v + $r : $v - $r;
        }

        return $v;
    }

    protected static function term(array $t, int &$p): float
    {
        $v = self::factor($t, $p);
        while (isset($t[$p]) && in_array($t[$p], ['*', '/'], true)) {
            $op = $t[$p++];
            $r = self::factor($t, $p);
            if ($op === '/' && $r == 0.0) {
                throw new InvalidArgumentException('Division by zero.');
            }
            $v = $op === '*' ? $v * $r : $v / $r;
        }

        return $v;
    }

    protected static function factor(array $t, int &$p): float
    {
        $tok = $t[$p] ?? null;
        if ($tok === '-') {
            $p++;

            return -self::factor($t, $p);
        }
        if ($tok === '(') {
            $p++;
            $v = self::expr($t, $p);
            if (($t[$p] ?? null) !== ')') {
                throw new InvalidArgumentException('A bracket is not closed.');
            }
            $p++;

            return $v;
        }
        if ($tok !== null && is_numeric($tok)) {
            $p++;

            return (float) $tok;
        }
        throw new InvalidArgumentException('The expression is not valid.');
    }
}
