<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Connectors;

use App\Domain\Integrations\Contracts\StaffAlertChannel;
use App\Domain\Integrations\Data\TestResult;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Support\IntegrationHttp;
use App\Support\Facades\Settings;
use Illuminate\Http\Client\Response;

/** Shared shape of the Slack / Teams / Telegram staff-alert connectors. */
abstract class StaffAlertConnector extends BaseConnector implements StaffAlertChannel
{
    public function __construct(protected readonly IntegrationHttp $http) {}

    /** @return list<array<string, mixed>> */
    protected function commonConfig(): array
    {
        return [
            ['key' => 'forward_notifications', 'label' => 'Send staff notifications here', 'type' => 'bool', 'default' => true, 'help' => 'Alerts from the notification bell (failed integrations, imports, replies) are also posted to this chat.'],
        ];
    }

    /** @return array<string, array{label: string, input: list<array<string, mixed>>}> */
    protected function commonActions(): array
    {
        return ['post_message' => ['label' => 'Post a message', 'input' => [['key' => 'text', 'label' => 'Message', 'type' => 'textarea', 'required' => true]]]];
    }

    public function test(IntegrationConnection $connection): TestResult
    {
        $this->post($connection, __('Test message from :product', ['product' => Settings::get('platform.product_name')->string()]));

        return new TestResult(true, __('Test message posted.'));
    }

    public function execute(string $action, array $input, IntegrationConnection $connection): array
    {
        if ($action !== 'post_message') {
            $this->unknownAction($action);
        }
        $this->post($connection, $this->input($input, 'text'));

        return ['posted' => true];
    }

    protected function ensureOk(Response $response): void
    {
        if (! $response->successful()) {
            throw new IntegrationException(__('The service refused the message (:status).', ['status' => $response->status()]));
        }
    }
}
