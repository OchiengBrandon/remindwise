<?php

declare(strict_types=1);

use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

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
