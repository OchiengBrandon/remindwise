<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Domain\Records\Models\Person;
use App\Support\Crypto\BlindIndex;
use App\Support\Phone\PhoneNormalizer;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelReader;
use Throwable;

/**
 * CSV/XLSX import of people (spec 04 §5, simplified): headers are matched by name, rows with an
 * invalid phone are reported, existing phone numbers are skipped as duplicates.
 */
final readonly class ImportPeople
{
    /** Accepted header spellings per field. */
    private const array HEADERS = [
        'first_name' => ['first_name', 'firstname', 'first name', 'name'],
        'last_name' => ['last_name', 'lastname', 'last name', 'surname'],
        'phone_primary' => ['phone', 'phone_number', 'mobile', 'phone_primary', 'telephone'],
        'email' => ['email', 'e-mail'],
        'gender' => ['gender', 'sex'],
        'date_of_birth' => ['date_of_birth', 'dob', 'birth_date', 'birthday'],
        'national_id' => ['national_id', 'id_number', 'id'],
        'town' => ['town', 'city'],
    ];

    public function __construct(private SavePerson $save) {}

    /** @return array{created: int, duplicates: int, invalid: int, errors: list<string>} */
    public function handle(string $path, string $extension): array
    {
        $result = ['created' => 0, 'duplicates' => 0, 'invalid' => 0, 'errors' => []];
        $line = 1;

        SimpleExcelReader::create($path, $extension)->getRows()->each(function (array $row) use (&$result, &$line): void {
            $line++;
            $data = $this->map($row);
            if (($data['first_name'] ?? '') === '') {
                $result['invalid']++;
                $result['errors'][] = __('Row :line: missing name.', ['line' => $line]);

                return;
            }

            if (isset($data['phone_primary'])) {
                $phone = PhoneNormalizer::e164($data['phone_primary']);
                if ($phone === null) {
                    $result['invalid']++;
                    $result['errors'][] = __('Row :line: invalid phone :phone.', ['line' => $line, 'phone' => $data['phone_primary']]);

                    return;
                }
                if (Person::query()->where('phone_primary_hash', BlindIndex::of($phone))->exists()) {
                    $result['duplicates']++;

                    return;
                }
                $data['phone_primary'] = $phone;
            }

            if (isset($data['date_of_birth'])) {
                try {
                    $data['date_of_birth'] = $this->date($data['date_of_birth']);
                } catch (Throwable) {
                    unset($data['date_of_birth']);
                }
            }

            $this->save->handle([...$data, 'source' => 'import']);
            $result['created']++;
        });

        $result['errors'] = array_slice($result['errors'], 0, 50);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function map(array $row): array
    {
        $normalised = [];
        foreach ($row as $header => $value) {
            $normalised[Str::of((string) $header)->lower()->trim()->replace('-', '_')->toString()] = $this->cell($value);
        }

        $data = [];
        foreach (self::HEADERS as $field => $aliases) {
            foreach ($aliases as $alias) {
                if (($normalised[$alias] ?? '') !== '') {
                    $data[$field] = $normalised[$alias];
                    break;
                }
            }
        }

        // A single "name" column holds the full name.
        if (! isset($data['last_name']) && isset($data['first_name']) && str_contains($data['first_name'], ' ')) {
            [$data['first_name'], $data['last_name']] = explode(' ', $data['first_name'], 2);
        }
        if (isset($data['gender'])) {
            $data['gender'] = strtolower($data['gender']);
        }

        return $data;
    }

    /** Cell value as text: spreadsheet date cells arrive as dates, numbers as numbers. */
    private function cell(mixed $value): string
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_scalar($value) => trim((string) $value),
            default => '',
        };
    }

    /** A typed date, or the day number Excel stores for a date cell without a date format. */
    private function date(string $value): string
    {
        if (ctype_digit($value) && strlen($value) <= 5) {
            // Excel day 1 is 1900-01-01; counting from 1899-12-30 absorbs its 1900 leap-year bug.
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->toDateString();
        }

        return CarbonImmutable::parse($value)->toDateString();
    }
}
