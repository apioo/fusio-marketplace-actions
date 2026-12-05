<?php
/**
 * Post a message to a Slack channel
 *
 * Sends a text message to a Slack channel using the selected Slack connection.
 *
 * ## Config
 * - `connection`: the Slack connection
 * - `channel`: optional default channel ID, can be overridden by the request payload
 *
 * ## Request
 * - `text` (required): the message text, supports Slack mrkdwn
 * - `channel` (optional): channel ID, overrides the configured channel
 * - `thread_ts` (optional): timestamp of a message to reply in its thread
 *
 * ## Response
 * `200` with `{"success": true, "channel": "...", "ts": "..."}`. Returns `400` if the text or channel is missing
 * and `500` if Slack rejects the message.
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
use SdkFabric\Slack\Client;
use SdkFabric\Slack\PostMessageRequest;

return
#[Connection('connection', 'Connection', 'The Slack connection used to post the message')]
#[Input('channel', 'Channel', 'text', 'Optional default channel ID, can be overridden by the request payload')]
function(ExecuteRequest $request, ExecuteContext $context, ConnectorInterface $connector, FactoryInterface $response, DispatcherInterface $dispatcher, LoggerInterface $logger) {
    $config = $context->getConfig();

    $connectionId = $config?->get('connection');
    if (empty($connectionId)) {
        throw new ConfigurationException('Missing connection');
    }

    $client = $connector->getConnection($connectionId);
    if (!$client instanceof Client) {
        throw new ConfigurationException('The configured connection is not a Slack connection, please select a SDK-Slack connection');
    }

    $payload = $request->getPayload();
    $text = $payload->text ?? null;
    $channel = $payload->channel ?? $config?->get('channel');
    if (empty($text) || empty($channel)) {
        return $response->badRequest('Provided text and channel are required');
    }

    try {
        $message = new PostMessageRequest();
        $message->setChannel($channel);
        $message->setText($text);
        if (!empty($payload->thread_ts)) {
            $message->setThreadTs($payload->thread_ts);
        }

        $result = $client->chat()->postMessage($message);
    } catch (\Throwable $e) {
        $logger->error('Could not post Slack message: ' . $e->getMessage());
        return $response->internalServerError('Could not post message');
    }

    if ($result->getOk() !== true) {
        $logger->error('Slack rejected the message: ' . $result->getError());
        return $response->internalServerError('Slack rejected the message: ' . $result->getError());
    }

    return $response->ok([
        'success' => true,
        'channel' => $result->getChannel(),
        'ts' => $result->getTs(),
    ]);
};
