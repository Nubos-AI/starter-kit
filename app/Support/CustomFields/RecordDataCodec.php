<?php

declare(strict_types=1);

namespace App\Support\CustomFields;

use App\Casts\EncryptedJsonValue;
use App\Models\FieldDefinition;
use JsonException;

class RecordDataCodec
{
    public function __construct(private readonly EncryptedJsonValue $encrypted) {}

    /**
     * @param  iterable<FieldDefinition>  $fields
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public function encode(iterable $fields, array $data): array
    {
        foreach ($this->encryptedFieldsIn($fields, $data) as $field) {
            $data[$field->key] = $this->encodeValue($field, $data[$field->key]);
        }

        return $data;
    }

    /**
     * @param  iterable<FieldDefinition>  $fields
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public function decode(iterable $fields, array $data): array
    {
        foreach ($this->encryptedFieldsIn($fields, $data) as $field) {
            $data[$field->key] = $this->decodeValue($field, $data[$field->key]);
        }

        return $data;
    }

    /**
     * @throws JsonException
     */
    public function encodeValue(FieldDefinition $field, mixed $value): mixed
    {
        return $field->is_encrypted ? $this->encrypted->set($field, $field->key, $value, []) : $value;
    }

    /**
     * @throws JsonException
     */
    public function decodeValue(FieldDefinition $field, mixed $value): mixed
    {
        return $field->is_encrypted ? $this->encrypted->get($field, $field->key, $value, []) : $value;
    }

    /**
     * @param  iterable<FieldDefinition>  $fields
     * @param  array<string, mixed>  $data
     * @return list<FieldDefinition>
     */
    private function encryptedFieldsIn(iterable $fields, array $data): array
    {
        $encrypted = [];

        foreach ($fields as $field) {
            if ($field->is_encrypted && array_key_exists($field->key, $data)) {
                $encrypted[] = $field;
            }
        }

        return $encrypted;
    }
}
