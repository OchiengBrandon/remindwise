<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Domain\Records\Models\Person;
use App\Domain\Records\Support\NumberGenerator;
use App\Models\User;
use App\Support\Facades\Settings;
use Illuminate\Support\Facades\Auth;

/** Creates or updates a person; new people get a number from the records number format. */
final readonly class SavePerson
{
    public function __construct(private NumberGenerator $numbers) {}

    /** @param array<string, mixed> $data validated fields */
    public function handle(array $data, ?Person $person = null): Person
    {
        if (! $person instanceof Person) {
            $person = new Person;
            $person->number = $this->numbers->next(
                'person',
                Settings::get('records.patient_number_format')->string(),
                Settings::get('records.patient_number_prefix')->string(),
            );
            $user = Auth::guard('web')->user();
            $person->created_by = $user instanceof User ? $user->id : null;
            $person->status = 'active';
        }

        $person->fill($data)->save();

        return $person;
    }
}
