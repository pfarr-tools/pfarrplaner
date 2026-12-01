<?php

namespace Tests\Unit;

use App\Casts\EncryptedSerializedAttribute;
use App\Http\Controllers\Api\LiturgyController as ApiLiturgyController;
use App\Http\Controllers\LiturgyItemController;
use App\Models\Liturgy\Item;
use App\Models\UserSetting;
use Illuminate\Http\Request;
use ReflectionMethod;
use Tests\Fixtures\SerializedWakeupProbe;
use Tests\TestCase;

/** Ensure request data cannot trigger PHP object deserialization. */
final class SerializedLiturgyDataUnitTest extends TestCase
{
    /** Existing serialized arrays cannot invoke object magic while reading an item. */
    public function test_item_data_disallows_classes_during_unserialization(): void
    {
        SerializedWakeupProbe::$wakeupExecuted = false;
        $serialized = serialize(['probe' => new SerializedWakeupProbe]);
        $item = new Item;
        $item->setRawAttributes(['serialized_data' => $serialized]);

        $data = $item->data;

        self::assertFalse(SerializedWakeupProbe::$wakeupExecuted);
        self::assertIsArray($data);
        self::assertInstanceOf(\__PHP_Incomplete_Class::class, $data['probe']);
    }

    /** Encrypted legacy serialized values also cannot invoke object magic. */
    public function test_encrypted_serialized_values_disallow_classes(): void
    {
        SerializedWakeupProbe::$wakeupExecuted = false;
        $encrypted = EncryptedSerializedAttribute::encrypt(['probe' => new SerializedWakeupProbe]);
        $setting = new UserSetting;
        $setting->setRawAttributes(['value' => $encrypted]);

        $value = $setting->value;

        self::assertFalse(SerializedWakeupProbe::$wakeupExecuted);
        self::assertIsArray($value);
        self::assertInstanceOf(\__PHP_Incomplete_Class::class, $value['probe']);
    }

    /** Neither liturgy endpoint accepts the legacy serialized field from requests. */
    public function test_request_validators_exclude_serialized_data(): void
    {
        $request = Request::create('/liturgy/item', 'POST', [
            'title' => 'Test',
            'instructions' => null,
            'data_type' => 'text',
            'data' => ['key' => 'value'],
            'serialized_data' => serialize(['probe' => new SerializedWakeupProbe]),
        ]);

        $apiValidated = $this->invokeValidator(new ApiLiturgyController, 'validateItemRequest', $request);
        $webValidated = $this->invokeValidator(new LiturgyItemController, 'validateRequest', $request);

        self::assertArrayNotHasKey('serialized_data', $apiValidated);
        self::assertArrayNotHasKey('serialized_data', $webValidated);
        self::assertNotContains('serialized_data', (new Item)->getFillable());
    }

    /**
     * Invoke a protected request validator through reflection.
     *
     * @param  object  $controller  Controller with a protected request validator.
     * @param  string  $methodName  Name of the validator method.
     * @param  Request  $request  Request data to validate.
     * @return array<string, mixed> Validated request fields.
     */
    private function invokeValidator(object $controller, string $methodName, Request $request): array
    {
        $method = new ReflectionMethod($controller, $methodName);
        $validated = $method->invoke($controller, $request);
        self::assertIsArray($validated);
        /** @var array<string, mixed> $validated */

        return $validated;
    }
}
