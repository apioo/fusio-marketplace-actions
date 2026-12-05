<?php
/**
 * Send a message to a Discord channel
 *
 * Posts a text message to a Discord channel using the selected Discord connection.
 *
 * ## Config
 * - `connection`: the Discord connection
 * - `channel_id`: optional default channel ID, can be overridden by the request payload
 *
 * ## Request
 * - `content` (required): the message text
 * - `channel_id` (optional): channel ID, overrides the configured channel
 *
 * ## Response
 * `201` with `{"success": true}`. Returns `400` if the content or channel is missing and `500` if Discord
 * rejects the message.
 */

use Fusio\Engine\ConnectorInterface;
use Fusio\Engine\DispatcherInterface;
use Fusio\Engine\Exception\ConfigurationException;
use Fusio\Engine\Form\Attribute\Connection;
use Fusio\Engine\Form\Attribute\Input;
use Fusio\Engine\Response\FactoryInterface;
use Fusio\Worker\ExecuteContext;
use Fusio\Worker\ExecuteRequest;
use Psr\Log\LoggerInterface;
use SdkFabric\Discord\Client;
use SdkFabric\Discord\Message;

return
#[Connection('connection', 'Connection', 'The Discord connection used to send the message')]
#[Input('channel_id', 'Channel ID', 'text', 'Optional default channel ID, can be overridden by the request payload')]
function(ExecuteRequest $request, ExecuteContext $context, ConnectorInterface $connector, FactoryInterface $response, DispatcherInterface $dispatcher, LoggerInterface $logger) {
    $config = $context->getConfig();

    $connectionId = $config?->get('connection');
    if (empty($connectionId)) {
        throw new ConfigurationException('Missing connection');
    }

    $client = $connector->getConnection($connectionId);
    if (!$client instanceof Client) {
        throw new ConfigurationException('The configured connection is not a Discord connection, please select a SDK-Discord connection');
    }

    $payload = $request->getPayload();
    $content = $payload->content ?? null;
    $channelId = $payload->channel_id ?? $config?->get('channel_id');
    if (empty($content) || empty($channelId)) {
        return $response->badRequest('Provided content and channel_id are required');
    }

    try {
        $message = new Message();
        $message->setContent($content);

        $client->message()->create((string) $channelId, $message);
    } catch (\Throwable $e) {
        $logger->error('Could not send Discord message: ' . $e->getMessage());
        return $response->internalServerError('Could not send message');
    }

    return $response->created([
        'success' => true,
        'message' => 'Message successfully sent',
    ]);
};
