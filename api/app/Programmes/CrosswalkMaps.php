<?php

declare(strict_types=1);

namespace App\Programmes;

/**
 * U2-4e (Srini, 15 Dec 2026): the links Mayura Consultancy Services drew between the outcomes the simulators and
 * lessons were written for and the unit standards of a programme's own curriculum, so an imported pack links its
 * content at launch without an AI key. They are applied as "linked by MCS, awaiting an expert": a subject expert
 * still confirms or removes each one in the crosswalk, and the AI proposes the rest when its key is set.
 *
 * Technical Support: the Workplace Practical Expectations guide's outcomes (TS-1.1 to TS-6.4) → the unit standards
 * of the Technical Support pack (NQF 4 learnership material, SAQA unit standard numbers).
 */
final class CrosswalkMaps
{
    /** @var array<string, array<string, list<string>>> programme code → earlier outcome → unit standard numbers */
    public const MAPS = [
        'technical-support' => [
            'TS-1.1' => ['14919', '10313', '252210'],
            'TS-1.2' => ['10313', '14919'],
            'TS-1.3' => ['14919', '10313'],
            'TS-1.4' => ['14919', '14938'],
            'TS-2.1' => ['14939', '14921'],
            'TS-2.2' => ['14938', '14917', '14921'],
            'TS-2.3' => ['14939', '114636'],
            'TS-2.4' => ['114636', '14944'],
            'TS-3.1' => ['14931', '14938'],
            'TS-3.2' => ['14938', '14927'],
            'TS-3.3' => ['14938', '14937'],
            'TS-3.4' => ['14944', '14938'],
            'TS-4.1' => ['14953', '14937', '14942'],
            'TS-4.2' => ['14942', '14913', '14938'],
            'TS-4.3' => ['14931', '14937'],
            'TS-4.4' => ['14937', '14919'],
            'TS-5.1' => ['14937'],
            'TS-5.2' => ['14937', '14919'],
            'TS-5.3' => ['14937'],
            'TS-5.4' => ['14937', '14926'],
            'TS-6.1' => ['14919', '119472'],
            'TS-6.2' => ['252210', '119472'],
            'TS-6.3' => ['119465', '14919'],
            'TS-6.4' => ['14919', '119465'],
        ],
    ];

    public const REASON = 'Mapped by Mayura Consultancy Services (simulator outcome to unit standard); awaiting a subject expert.';

    /**
     * The curriculum outcomes an earlier outcome serves: every outcome of the listed unit standards (US{n} or its
     * specific outcomes US{n}-SO{k}).
     *
     * @param  list<string>  $curriculum  the version's outcome codes
     * @return list<string>
     */
    public static function targets(string $programme, string $from, array $curriculum): array
    {
        $out = [];
        foreach (self::MAPS[$programme][$from] ?? [] as $us) {
            foreach ($curriculum as $code) {
                if (preg_match('/(^|-)US'.$us.'(-SO\d+)?$/', $code) === 1) {
                    $out[] = $code;
                }
            }
        }

        return array_values(array_unique($out));
    }
}
