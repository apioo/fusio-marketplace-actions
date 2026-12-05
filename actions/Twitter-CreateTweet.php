<?php
/**
 * Publish a tweet on Twitter / X
 *
 * Posts a new tweet using the selected Twitter connection.
 *
 * ## Config
 * - `connection`: the Twitter connection, the authorized account needs the `tweet.write` scope
 *
 * ## Request
 * - `text` (required): the tweet text, max 280 characters
 *
 * ## Response
 * `201` with `{"success": true, "id": "...", "text": "..."}`. Returns `400` if the text is missing or too long
 * and `500` if Twitter rejects the tweet.
 */

use Fusio\Engine\ConnectorInterface;
use Fusio\Engine\DispatcherInterface;
use Fusio\Engine\Exception\ConfigurationException;
use Fusio\Engine\Form\Attribute\Connection;
use Fusio\Engine\Response\FactoryInterface;
use Fusio\Worker\ExecuteContext;
use Fusio\Worker\ExecuteRequest;
use Psr\Log\LoggerInterface;
use SdkFabric\Twitter\Client;
use SdkFabric\Twitter\Tweet;

return
#[Connection('connection', 'Connection', 'The Twitter connection used to publish the tweet')]
function(ExecuteRequest $request, ExecuteContext $context, ConnectorInterface $connector, FactoryInterface $response, DispatcherInterface $dispatcher, LoggerInterface $logger) {
    $connectionId = $context->getConfig()?->get('connection');
    if (empty($connectionId)) {
        throw new ConfigurationException('Missing connection');
    }

    $client = $connector->getConnection($connectionId);
    if (!$client instanceof Client) {
        throw new ConfigurationException('The configured connection is not a Twitter connection, please select a SDK-Twitter connection');
    }

    $text = $request->getPayload()->text ?? null;
    if (empty($text)) {
        return $response->badRequest('Provided text is empty');
    }
    if (mb_strlen($text) > 280) {
        return $response->badRequest('Provided text is longer than 280 characters');
    }

    try {
        $tweet = new Tweet();
        $tweet->setText($text);

        $result = $client->tweet()->create($tweet);
    } catch (\Throwable $e) {
        $logger->error('Could not create tweet: ' . $e->getMessage());
        return $response->internalServerError('Could not create tweet');
    }

    return $response->created([
        'success' => true,
        'id' => $result->getData()?->getId(),
        'text' => $result->getData()?->getText(),
    ]);
};
