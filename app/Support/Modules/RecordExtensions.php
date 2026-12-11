<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Contracts\Modules\RecordCreationExtensionInterface;
use App\Contracts\Modules\RecordMutationExtensionInterface;
use App\Contracts\Modules\RecordPresentationExtensionInterface;
use App\Contracts\Modules\RecordRelocatedFieldsInterface;
use App\Contracts\Modules\RecordSuppliedValuesInterface;
use App\Contracts\Modules\RecordUpdateExtensionInterface;
use App\Exceptions\Modules\ExtensionPayloadCollisionException;
use App\Models\CustomRecord;
use App\Models\ObjectType;
use App\Models\User;
use Closure;

class RecordExtensions
{
    /**
     * @param  iterable<RecordCreationExtensionInterface>  $creation
     * @param  iterable<RecordPresentationExtensionInterface>  $presentation
     * @param  iterable<RecordMutationExtensionInterface>  $mutations
     * @param  iterable<RecordUpdateExtensionInterface>  $updates
     * @param  iterable<RecordSuppliedValuesInterface>  $suppliers
     * @param  iterable<RecordRelocatedFieldsInterface>  $relocators
     */
    public function __construct(private readonly RegisteredModuleComponents $components, private readonly iterable $creation = [], private readonly iterable $presentation = [], private readonly iterable $mutations = [], private readonly iterable $updates = [], private readonly iterable $suppliers = [], private readonly iterable $relocators = []) {}

    public function saved(CustomRecord $record): void
    {
        foreach ($this->components->only($this->mutations) as $extension) {
            $extension->saved($record);
        }
    }

    /** @param array<string, mixed> $input */
    public function created(CustomRecord $record, array $input): void
    {
        foreach ($this->components->only($this->creation) as $extension) {
            $extension->created($record, $input);
        }
    }

    /** @param array<string, mixed> $input */
    public function updated(CustomRecord $record, array $input): void
    {
        foreach ($this->components->only($this->updates) as $extension) {
            $extension->updated($record, $input);
        }
    }

    public function deleting(CustomRecord $record): void
    {
        foreach ($this->components->only($this->mutations) as $extension) {
            $extension->deleting($record);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function attributes(ObjectType $objectType, array $input): array
    {
        return $this->merged('attributes', $this->components->only($this->creation), static fn (RecordCreationExtensionInterface $extension): array => $extension->attributes($objectType, $input));
    }

    /** @return array<string, mixed> */
    public function auditAttributes(CustomRecord $record): array
    {
        return $this->merged('auditAttributes', $this->components->only($this->creation), static fn (RecordCreationExtensionInterface $extension): array => $extension->auditAttributes($record));
    }

    /** @return array<string, mixed> */
    public function duplicateAttributes(CustomRecord $record): array
    {
        return $this->merged('duplicateAttributes', $this->components->only($this->creation), static fn (RecordCreationExtensionInterface $extension): array => $extension->duplicateAttributes($record));
    }

    /** @return array<string, mixed> */
    public function form(ObjectType $objectType, User $user, ?CustomRecord $record = null): array
    {
        return $this->merged('form', $this->components->only($this->presentation), static fn (RecordPresentationExtensionInterface $extension): array => $extension->form($objectType, $user, $record));
    }

    /** @return array<string, mixed> */
    public function index(ObjectType $objectType, User $user): array
    {
        return $this->merged('index', $this->components->only($this->presentation), static fn (RecordPresentationExtensionInterface $extension): array => $extension->index($objectType, $user));
    }

    /** @return array<string, mixed> */
    public function resource(CustomRecord $record): array
    {
        return $this->merged('resource', $this->components->only($this->presentation), static fn (RecordPresentationExtensionInterface $extension): array => $extension->resource($record));
    }

    /** @return array<string, mixed> */
    public function suppliedValues(CustomRecord $record): array
    {
        return $this->merged('suppliedValues', $this->components->only($this->suppliers), static fn (RecordSuppliedValuesInterface $extension): array => $extension->suppliedValues($record));
    }

    /** @return list<string> */
    public function relocatedFieldKeys(ObjectType $objectType): array
    {
        $keys = [];
        foreach ($this->components->only($this->relocators) as $relocator) {
            $keys = [...$keys, ...$relocator->relocatedFieldKeys($objectType)];
        }

        return array_values(array_unique($keys));
    }

    /**
     * @template TExtension of object
     *
     * @param  list<TExtension>  $extensions
     * @param  Closure(TExtension): array<string, mixed>  $contribution
     * @return array<string, mixed>
     *
     * @throws ExtensionPayloadCollisionException
     */
    private function merged(string $hook, array $extensions, Closure $contribution): array
    {
        $payload = [];
        $origins = [];

        foreach ($extensions as $extension) {
            foreach ($contribution($extension) as $key => $value) {
                if (array_key_exists($key, $payload)) {
                    throw new ExtensionPayloadCollisionException($hook, (string) $key, $origins[$key], $extension::class);
                }

                $payload[$key] = $value;
                $origins[$key] = $extension::class;
            }
        }

        return $payload;
    }
}
