<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Orders\Actions\SaveOrder;
use App\Domain\Records\Actions\SavePerson;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Actions\ChangeAppointmentStatus;
use App\Domain\Scheduling\Actions\SaveAppointment;
use App\Domain\Scheduling\Models\AppointmentType;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessPacks;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo data for the eye clinic workspace (spec 19 C14, scaled down): patients with Kenyan names,
 * past visits with recalls, today's list, upcoming bookings and spectacle orders in every stage.
 * Uses the real actions, so reminders are planned exactly as in production (log SMS driver).
 */
final class DemoSeeder extends Seeder
{
    private const array FIRST = ['Wanjiru', 'Achieng', 'Kamau', 'Otieno', 'Njeri', 'Mwangi', 'Akinyi', 'Kiprop', 'Chebet', 'Mutua', 'Wambui', 'Omondi', 'Nyambura', 'Kipchoge', 'Atieno', 'Mohamed', 'Halima', 'Juma', 'Zawadi', 'Baraka'];

    private const array LAST = ['Kamau', 'Odhiambo', 'Wanjala', 'Mutiso', 'Kiprotich', 'Njoroge', 'Ouma', 'Chepkoech', 'Maina', 'Hassan', 'Onyango', 'Wekesa', 'Kariuki', 'Rotich', 'Mwende'];

    public function run(CurrentTenant $current, SavePerson $people, SaveAppointment $book, ChangeAppointmentStatus $status, SaveOrder $orders, Clock $clock): void
    {
        $tenant = Tenant::query()->where('slug', 'eldoret-eye')->first();
        if ($tenant === null || Person::acrossTenants()->where('tenant_id', $tenant->id)->exists()) {
            return;
        }
        BusinessPacks::apply($tenant, 'eye_clinic');
        Settings::set('general.support_phone', '+254711000000', Scope::tenant($tenant), 'Demo data');

        $current->runAs($tenant, function () use ($people, $book, $status, $orders, $clock): void {
            ChannelProvider::query()->firstOrCreate(['driver_key' => 'log'], [
                'channel' => 'sms', 'name' => 'Training (log)', 'credentials' => [], 'config' => ['mark_delivered' => true],
                'default_sender_id' => 'EYECENTRE', 'dlr_secret' => Str::random(40), 'is_active' => true, 'is_default' => true,
            ]);
            mt_srand(42);
            $types = AppointmentType::query()->orderBy('sort_order')->pluck('id')->all();
            $tz = $clock->now()->setTimezone('Africa/Nairobi');

            $patients = [];
            for ($i = 0; $i < 40; $i++) {
                $patients[] = $people->handle([
                    'first_name' => self::FIRST[$i % count(self::FIRST)],
                    'last_name' => self::LAST[($i * 7) % count(self::LAST)],
                    'gender' => $i % 2 === 0 ? 'female' : 'male',
                    'date_of_birth' => $tz->subYears(8 + ($i * 3) % 70)->subDays($i * 11)->toDateString(),
                    'phone_primary' => sprintf('+25470%07d', 1000 + $i),
                    'preferred_language' => $i % 3 === 0 ? 'sw' : 'en',
                    'source' => 'walk_in',
                ]);
            }

            // Past visits: completed appointments create visits and recall dates.
            foreach (array_slice($patients, 0, 24) as $i => $p) {
                $at = $tz->subDays(30 + $i * 13)->setTime(9 + $i % 7, 0);
                $a = $book->handle(['person_id' => $p->id, 'appointment_type_id' => $types[$i % 3], 'starts_at' => $at->toIso8601String()]);
                $status->handle($a, $i % 8 === 7 ? 'no_show' : 'completed');
            }

            // Today's list across the board.
            foreach (['completed', 'in_progress', 'arrived', 'confirmed', 'booked', 'booked'] as $i => $s) {
                $a = $book->handle(['person_id' => $patients[24 + $i]->id, 'appointment_type_id' => $types[$i % count($types)], 'starts_at' => $tz->setTime(8 + $i, 30)->toIso8601String()]);
                if ($s !== 'booked') {
                    $status->handle($a, $s);
                }
            }

            // Upcoming bookings over the next two weeks.
            foreach (array_slice($patients, 30, 10) as $i => $p) {
                $book->handle(['person_id' => $p->id, 'appointment_type_id' => $types[$i % count($types)], 'starts_at' => $tz->addDays(1 + $i)->setTime(9 + $i % 6, 0)->toIso8601String()]);
            }

            // Spectacle orders in every stage.
            foreach (['ordered', 'sent_to_lab', 'in_lab', 'in_lab', 'quality_check', 'ready_for_collection', 'ready_for_collection', 'collected'] as $i => $stage) {
                $order = $orders->handle([
                    'person_id' => $patients[$i * 3]->id,
                    'attributes' => ['frame_brand' => ['Ray-Ban', 'Silhouette', 'Oakley', 'Vogue'][$i % 4], 'frame_model' => 'M'.(100 + $i), 'lens_type' => ['Single vision', 'Progressive', 'Bifocal'][$i % 3], 'lab' => 'Nairobi Optical Lab'],
                    'promised_date' => $tz->addDays($i - 2)->toDateString(),
                    'total_minor' => 900000 + $i * 150000,
                    'paid_minor' => $i % 2 === 0 ? 500000 : 900000 + $i * 150000,
                ]);
                if ($stage !== 'ordered') {
                    $orders->move($order, $stage);
                }
            }
        });
    }
}
