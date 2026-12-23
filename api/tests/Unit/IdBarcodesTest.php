<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Apply\IdReader;
use PHPUnit\Framework\TestCase;

/** OB-10: the barcodes on the back of a smart ID card (invented specimen data). */
final class IdBarcodesTest extends TestCase
{
    public function test_the_pdf417_gives_names_and_number_and_the_code39_the_number(): void
    {
        $pdf417 = 'SPECIMEN|THANDO JAMES|M|RSA|9507125009089|12 JUL 1995|RSA|CITIZEN|01 JAN 2020|12345|0123456789|1234567890';
        $read = IdReader::barcodes(['9507125009089', $pdf417]);
        $this->assertSame(['9507125009089', 'SPECIMEN', 'THANDO JAMES', '1995-07-12'], [$read['id_number'] ?? null, $read['surname'] ?? null, $read['first_names'] ?? null, $read['date_of_birth'] ?? null]);
        $this->assertSame([null, '9507125009089'], [IdReader::barcodes(['9507125009089'])['surname'] ?? null, IdReader::barcodes(['9507125009089'])['id_number'] ?? null]);
        // A number that fails its check digit, or no number at all: nothing.
        $this->assertNull(IdReader::barcodes(['SPECIMEN|THANDO|M|RSA|9507125009088|x', 'hello']));
    }
}
