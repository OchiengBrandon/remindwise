<?php

declare(strict_types=1);

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Exceptions\ScopeNotAllowed;
use App\Domain\Settings\Exceptions\UnknownSetting;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Services\SettingsService;
use App\Domain\Settings\Support\Scope;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Saves one editor page atomically (spec 02 §5): every change validates, or nothing is written.
 * Errors come back keyed `values.<setting key>`.
 */
final readonly class SaveSettings
{
    public function __construct(private SettingsService $settings) {}

    /**
     * @param  array<string, mixed>  $values  key => new value
     * @param  list<string>  $resets  keys to reset to the inherited value
     * @param  Closure(SettingDefinition): bool  $mayEdit
     */
    public function handle(Scope $scope, array $values, array $resets, Closure $mayEdit, ?string $reason = null): int
    {
        $errors = [];
        $changed = 0;

        DB::beginTransaction();
        try {
            foreach ($values as $key => $value) {
                $errors += $this->apply((string) $key, $mayEdit, function (SettingDefinition $d) use ($value, $scope, $reason): void {
                    // An untouched secret arrives as its mask; only a replacement is written.
                    if ($d->isSecret() && $value === null) {
                        return;
                    }
                    $this->settings->set($d->key, $value, $scope, $reason);
                });
                $changed++;
            }
            foreach ($resets as $key) {
                $errors += $this->apply($key, $mayEdit, fn (SettingDefinition $d) => $this->settings->reset($d->key, $scope, $reason));
                $changed++;
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->settings->refresh();
            throw $e;
        }

        return $changed;
    }

    /**
     * @param  Closure(SettingDefinition): bool  $mayEdit
     * @param  Closure(SettingDefinition): mixed  $write
     * @return array<string, list<string>>
     */
    private function apply(string $key, Closure $mayEdit, Closure $write): array
    {
        try {
            $definition = $this->settings->definition($key);
        } catch (UnknownSetting) {
            return ['values.'.$key => [__('Unknown setting.')]];
        }

        if (! $mayEdit($definition)) {
            return ['values.'.$key => [__('You cannot change this setting.')]];
        }

        try {
            $write($definition);
        } catch (ValidationException $e) {
            return ['values.'.$key => array_values($e->validator->errors()->all())];
        } catch (ScopeNotAllowed) {
            return ['values.'.$key => [__('This setting cannot be changed here.')]];
        }

        return [];
    }
}
