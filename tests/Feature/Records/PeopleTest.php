<?php

declare(strict_types=1);

use App\Domain\Records\Models\Group;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\SimpleExcel\SimpleExcelWriter;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
});

it('creates people with numbers, normalised phones and duplicate protection, and finds them by phone', function (): void {
    $this->actingAs($this->owner)->post('/t/eye/people', ['first_name' => 'Wanjiru', 'last_name' => 'Kamau', 'phone_primary' => '0712 345 678'])->assertRedirect();
    $person = Person::acrossTenants()->sole();

    expect($person->phone_primary)->toBe('+254712345678')->and($person->number)->toMatch('/^P-\d{4}-00001$/')->and($person->display_name)->toBe('Wanjiru Kamau');

    $this->post('/t/eye/people', ['first_name' => 'Other', 'phone_primary' => '+254712345678'])->assertSessionHasErrors('phone_primary');
    $this->get('/t/eye/people?q=0712345678')->assertInertia(fn (Assert $p): Assert => $p->where('people.total', 1));
    $this->get('/t/eye/people?q=kamau')->assertInertia(fn (Assert $p): Assert => $p->where('people.total', 1));
});

it('imports a CSV, skipping duplicates and invalid rows', function (): void {
    $csv = "first_name,last_name,phone\nAchieng,Otieno,0722000111\nDup,Person,0722000111\nBad,Phone,123\n";
    $this->actingAs($this->owner)->post('/t/eye/people/import', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])->assertRedirect();

    expect(Person::acrossTenants()->count())->toBe(1);
    $this->get('/t/eye/people/export')->assertOk();
});

it('imports an Excel sheet where dates are real date cells and numbers are numbers', function (): void {
    $path = sys_get_temp_dir().'/people-'.uniqid().'.xlsx';
    SimpleExcelWriter::create($path)
        ->addRow(['first_name' => 'Peter Otieno', 'phone' => '0722000222', 'gender' => 'Male', 'date_of_birth' => new DateTimeImmutable('1990-01-02'), 'national_id' => 12345678])
        ->close();

    $this->actingAs($this->owner)->post('/t/eye/people/import', ['file' => new UploadedFile($path, 'patients.xlsx', null, null, true)])->assertRedirect();

    $person = Person::acrossTenants()->sole();
    expect($person->first_name)->toBe('Peter')->and($person->last_name)->toBe('Otieno')
        ->and($person->date_of_birth?->toDateString())->toBe('1990-01-02')
        ->and($person->gender)->toBe('male');
});

it('imports the patient template filled in Excel, with typed and real date cells', function (): void {
    $path = sys_get_temp_dir().'/people-'.uniqid().'.xlsx';
    copy(base_path('tests/fixtures/people-import.xlsx'), $path);

    $this->actingAs($this->owner)->post('/t/eye/people/import', ['file' => new UploadedFile($path, 'patients.xlsx', null, null, true)])->assertRedirect();

    $people = Person::acrossTenants()->orderBy('first_name')->get();
    expect($people)->toHaveCount(2)
        ->and($people[0]->first_name)->toBe('Jane')
        ->and($people[0]->phone_primary)->toBe('+254712345678')
        ->and($people[0]->date_of_birth?->toDateString())->toBe('1985-03-15')
        ->and($people[1]->last_name)->toBe('Otieno')
        ->and($people[1]->date_of_birth?->toDateString())->toBe('1990-01-02');
});

it('adds imported people to a group, creating it by name and re-using it on the next upload', function (): void {
    $csv = "first_name,last_name,phone\nAchieng,Otieno,0722000111\nBad,Phone,123\n";
    $this->actingAs($this->owner)->post('/t/eye/people/import', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv), 'group' => '2024 Patients'])->assertRedirect();

    $group = Group::acrossTenants()->where('name', '2024 Patients')->sole();
    expect($group->type)->toBe(Group::STATIC)->and($group->members()->count())->toBe(1)->and($group->member_count_cached)->toBe(1);

    // Second file: one new person plus one already in the system — both end up in the same (case-insensitive) group.
    $csv = "first_name,phone\nWanjiru,0722000222\nAchieng,0722000111\n";
    $this->post('/t/eye/people/import', ['file' => UploadedFile::fake()->createWithContent('q.csv', $csv), 'group' => '2024 patients'])->assertRedirect();

    expect(Group::acrossTenants()->count())->toBe(1)->and($group->members()->count())->toBe(2)->and(Person::acrossTenants()->count())->toBe(2);
});

it('refuses to import into a dynamic group and imports without a group by default', function (): void {
    $this->actingAs($this->owner)->post('/t/eye/groups', ['name' => 'Recall due', 'type' => 'dynamic', 'rule' => 'recall_due_30d'])->assertSessionHasNoErrors();
    $dynamic = Group::acrossTenants()->sole();
    $csv = "first_name,phone\nAchieng,0722000111\n";

    $this->post('/t/eye/people/import', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv), 'group' => 'recall due'])->assertSessionHasErrors('group');
    expect(Person::acrossTenants()->count())->toBe(0);

    $this->post('/t/eye/people/import', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])->assertRedirect();
    expect(Person::acrossTenants()->count())->toBe(1)->and($dynamic->fresh()->members()->count())->toBe(0);
});

it('imports the notes column (prescription history) into the encrypted patient notes', function (): void {
    $path = sys_get_temp_dir().'/people-'.uniqid().'.xlsx';
    SimpleExcelWriter::create($path)
        ->addRow(['first_name' => 'Jane', 'last_name' => 'Wanjiku', 'phone' => '0722000333', 'notes' => "2024-01-02  [BE]-0.25\n2025-03-04  [RE]-0.50 [LE]-0.75 ADD+1.00"])
        ->close();

    $this->actingAs($this->owner)->post('/t/eye/people/import', ['file' => new UploadedFile($path, 'patients.xlsx', null, null, true)])->assertRedirect();

    $person = Person::acrossTenants()->sole();
    expect($person->notes)->toContain('2024-01-02  [BE]-0.25')->and($person->notes)->toContain('ADD+1.00');
});
