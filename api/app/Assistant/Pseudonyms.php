<?php

declare(strict_types=1);

namespace App\Assistant;

/**
 * J3a POPIA: learner names never go to the AI service. Each name becomes "Learner 1", "Learner 2"… for one question,
 * and the names are put back into the answer on our side.
 */
final class Pseudonyms
{
    /** @var array<string, string> alias → real name */
    private array $map = [];

    public function alias(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $found = array_search($name, $this->map, true);
        if (is_string($found)) {
            return $found;
        }
        $alias = 'Learner '.(count($this->map) + 1);
        $this->map[$alias] = $name;

        return $alias;
    }

    /** Puts the real names back ("Learner 12" before "Learner 1"). */
    public function restore(string $text): string
    {
        return preg_replace_callback('/\bLearner (\d+)\b/u', fn (array $m) => $this->map['Learner '.$m[1]] ?? $m[0], $text) ?? $text;
    }

    /** Takes names out of what the person typed, so a name in the question is not sent either. */
    public function hide(string $text): string
    {
        foreach ($this->map as $alias => $name) {
            $text = str_ireplace($name, $alias, $text);
            $first = explode(' ', $name)[0];
            if (mb_strlen($first) >= 3) {
                $text = preg_replace('/\b'.preg_quote($first, '/').'\b/iu', $alias, $text) ?? $text;
            }
        }

        return $text;
    }
}
