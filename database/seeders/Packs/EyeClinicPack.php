<?php

declare(strict_types=1);

namespace Database\Seeders\Packs;

use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Scheduling\Models\AppointmentType;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Facades\Settings;

/**
 * Eye clinic business pack (spec 19 §C): workspace-level wording, lists, order pipeline,
 * appointment types and en/sw templates. Add-only, so re-applying never overwrites edits.
 */
final class EyeClinicPack
{
    public const string KEY = 'eye_clinic';

    public function apply(Tenant $tenant): void
    {
        resolve(CurrentTenant::class)->runAs($tenant, function () use ($tenant): void {
            $scope = Scope::tenant($tenant);
            foreach ($this->settings() as $key => $value) {
                if (Settings::for($tenant)->get($key)->source === null) {
                    Settings::set($key, $value, $scope, 'Eye clinic pack');
                }
            }

            foreach ($this->appointmentTypes() as $i => [$key, $en, $sw, $minutes, $color, $prepEn, $prepSw, $recall]) {
                AppointmentType::query()->firstOrCreate(['key' => $key], [
                    'name' => ['en' => $en, 'sw' => $sw], 'duration_minutes' => $minutes, 'color' => $color,
                    'prep_instructions' => array_filter(['en' => $prepEn, 'sw' => $prepSw]), 'recall_interval' => $recall,
                    'is_active' => true, 'sort_order' => $i * 10,
                ]);
            }

            $this->addTemplates();

            resolve(EyeClinicAutomations::class)->apply();
        });
    }

    /**
     * Adds templates this pack version introduced to a workspace that already uses it (run on every
     * deploy by `remindwise:seed`); existing templates, including edited ones, are left alone.
     */
    public function addMissingTemplates(Tenant $tenant): void
    {
        resolve(CurrentTenant::class)->runAs($tenant, fn () => $this->addTemplates());
    }

    private function addTemplates(): void
    {
        /** @var array<string, array{0: string, 1: string, 2: string, 3: string}> $templates */
        $templates = require __DIR__.'/data/eye_clinic_templates.php';
        foreach ($templates as $key => [$name, $category, $en, $sw]) {
            foreach (['en' => $en, 'sw' => $sw] as $language => $body) {
                SmsTemplate::query()->firstOrCreate(['key' => $key, 'language' => $language], ['name' => $name, 'category' => $category, 'body' => $body, 'is_active' => true, 'version' => 1]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function settings(): array
    {
        return [
            'terminology.person.one' => 'Patient',
            'terminology.person.other' => 'Patients',
            'terminology.appointment.one' => 'Appointment',
            'terminology.appointment.other' => 'Appointments',
            'terminology.order.one' => 'Spectacle Order',
            'terminology.order.other' => 'Spectacle Orders',
            'terminology.practitioner.one' => 'Optometrist',
            'records.patient_number_prefix' => 'EC',
            'orders.number_prefix' => 'SO',
            'records.insurance_schemes' => array_map(static fn (string $s): array => ['value' => strtolower(str_replace([' ', '/'], '_', $s)), 'label' => $s],
                ['NHIF/SHA', 'AAR', 'Jubilee', 'Britam', 'CIC', 'Madison', 'Old Mutual', 'Cash', 'Other']),
            'orders.stages' => [
                ['key' => 'ordered', 'label' => 'Ordered', 'color' => '#64748B', 'stage' => 'open'],
                ['key' => 'sent_to_lab', 'label' => 'Sent to lab', 'color' => '#6366F1', 'stage' => 'open'],
                ['key' => 'in_lab', 'label' => 'In lab', 'color' => '#F59E0B', 'stage' => 'open'],
                ['key' => 'quality_check', 'label' => 'Quality check', 'color' => '#8B5CF6', 'stage' => 'open'],
                ['key' => 'ready_for_collection', 'label' => 'Ready for collection', 'color' => '#10B981', 'stage' => 'ready'],
                ['key' => 'collected', 'label' => 'Collected', 'color' => '#0EA5E9', 'stage' => 'collected'],
                ['key' => 'remake', 'label' => 'Remake', 'color' => '#EF4444', 'stage' => 'open'],
                ['key' => 'cancelled', 'label' => 'Cancelled', 'color' => '#94A3B8', 'stage' => 'cancelled'],
            ],
            'orders.fields' => [
                ['key' => 'frame_brand', 'label' => 'Frame brand', 'type' => 'string'],
                ['key' => 'frame_model', 'label' => 'Frame model', 'type' => 'string'],
                ['key' => 'frame_colour', 'label' => 'Frame colour', 'type' => 'string'],
                ['key' => 'lens_type', 'label' => 'Lens type', 'type' => 'string'],
                ['key' => 'lab', 'label' => 'Lab', 'type' => 'string'],
            ],
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: int, 4: string, 5: string|null, 6: string|null, 7: string|null}> */
    private function appointmentTypes(): array
    {
        return [
            ['comprehensive_exam', 'Comprehensive eye exam', 'Uchunguzi kamili wa macho', 30, '#0EA5E9', 'Bring your current glasses and any eye drops you use.', 'Leta miwani yako ya sasa na matone yoyote ya macho unayotumia.', 'P1Y'],
            ['cl_fitting', 'Contact lens fitting', 'Kupima lenzi za mguso', 45, '#8B5CF6', 'Bring your current contact lenses and case.', 'Leta lenzi zako za sasa na kisanduku chake.', 'P1Y'],
            ['cl_review', 'Contact lens review', 'Ukaguzi wa lenzi za mguso', 20, '#A855F7', null, null, 'P6M'],
            ['spectacle_collection', 'Spectacle collection', 'Kuchukua miwani', 10, '#10B981', null, null, null],
            ['post_op_review', 'Post-op review', 'Ukaguzi baada ya upasuaji', 15, '#F97316', 'Bring your eye drops with you.', 'Kuja na matone yako ya macho.', null],
            ['glaucoma_review', 'Glaucoma review', 'Ukaguzi wa glaucoma', 30, '#EF4444', null, null, 'P6M'],
            ['diabetic_screening', 'Diabetic retinopathy screening', 'Uchunguzi wa macho kwa wenye kisukari', 30, '#F59E0B', 'Do not drive after dilation; come with someone if you can.', 'Usiendeshe gari baada ya kupanuliwa macho; kuja na mtu ukiweza.', 'P1Y'],
            ['paediatric_exam', 'Paediatric eye exam', 'Uchunguzi wa macho kwa watoto', 30, '#22C55E', null, null, 'P1Y'],
            ['oct', 'OCT scan', 'Kipimo cha OCT', 20, '#64748B', null, null, null],
        ];
    }
}
