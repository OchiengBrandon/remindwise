<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

/**
 * Discovers every Eloquent model in app/ so isolation tests automatically cover models added
 * by later modules (spec 01 §8, spec 17 §3: "tenant isolation for every model").
 */
final class TenantModelCatalog
{
    /** @return list<class-string<Model>> */
    public static function allModels(): array
    {
        $models = [];

        foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php') as $file) {
            $class = 'App\\'.Str::of($file->getRelativePathname())->replace(['/', '.php'], ['\\', ''])->toString();

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)) {
                continue;
            }

            /** @var class-string<Model> $class */
            $models[] = $class;
        }

        sort($models);

        return $models;
    }

    /** @return list<class-string<Model>> */
    public static function tenantOwnedModels(): array
    {
        return array_values(array_filter(
            self::allModels(),
            static fn (string $class): bool => in_array(BelongsToTenant::class, class_uses_recursive($class), true),
        ));
    }

    /** @return array<string, array{0: class-string<Model>}> dataset keyed by short class name */
    public static function dataset(): array
    {
        $dataset = [];

        foreach (self::tenantOwnedModels() as $class) {
            $dataset[class_basename($class)] = [$class];
        }

        return $dataset;
    }
}
