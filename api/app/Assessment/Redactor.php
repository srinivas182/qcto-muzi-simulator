<?php

declare(strict_types=1);

namespace App\Assessment;

/**
 * U7-4c: replaces known names with placeholders, and any ID number, phone number or email address, before text
 * goes to an AI service. Longest names first so "Sipho Ndlovu" becomes one [LEARNER], not two.
 */
final class Redactor
{
    /** @var array<string, string> name => placeholder */
    private array $names = [];

    private int $count = 0;

    /** @param array<string, list<string>> $terms placeholder => names */
    public function __construct(array $terms)
    {
        foreach ($terms as $placeholder => $list) {
            foreach ($list as $name) {
                $name = trim($name);
                if (mb_strlen($name) >= 3) {
                    $this->names[$name] = $placeholder;
                }
            }
        }
        uksort($this->names, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
    }

    public function clean(string $text): string
    {
        foreach ($this->names as $name => $placeholder) {
            $text = (string) preg_replace('/(?<![\p{L}])'.preg_quote($name, '/').'(?![\p{L}])/iu', $placeholder, $text, -1, $n);
            $this->count += $n;
        }
        foreach (['/\b\d{13}\b/' => '[ID]', '/[\w.+-]+@[\w-]+\.[\w.-]+/' => '[EMAIL]', '/(?<!\d)(?:\+27|0)[\s-]?\d{2}[\s-]?\d{3}[\s-]?\d{4}(?!\d)/' => '[PHONE]'] as $re => $placeholder) {
            $text = (string) preg_replace($re, $placeholder, $text, -1, $n);
            $this->count += $n;
        }

        return $text;
    }

    public function count(): int
    {
        return $this->count;
    }
}
