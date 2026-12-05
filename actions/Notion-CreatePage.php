<?php
/**
 * Create a page in a Notion database
 *
 * Adds a new page (row) with a title to a Notion database using the selected Notion connection.
 *
 * ## Config
 * - `connection`: the Notion connection
 * - `database_id`: the ID of the database, the integration must have access to it
 *
 * ## Request
 * - `title` (required): the title of the new page
 * - `title_property` (optional): name of the title property of the database, defaults to `Name`
 *
 * ## Response
 * `201` with `{"success": true, "id": "...", "url": "..."}`. Returns `400` if the title is missing and `500`
 * if Notion rejects the page.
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
use PSX\Record\Record;
use SdkFabric\Notion\Client;
use SdkFabric\Notion\DatabaseParentId;
use SdkFabric\Notion\Page;

return
#[Connection('connection', 'Connection', 'The Notion connection used to create the page')]
#[Input('database_id', 'Database ID', 'text', 'The ID of the Notion database')]
function(ExecuteRequest $request, ExecuteContext $context, ConnectorInterface $connector, FactoryInterface $response, DispatcherInterface $dispatcher, LoggerInterface $logger) {
    $config = $context->getConfig();

    $connectionId = $config?->get('connection');
    $databaseId = $config?->get('database_id');
    if (empty($connectionId) || empty($databaseId)) {
        throw new ConfigurationException('Missing connection or database ID');
    }

    $titleProperty = $request->getPayload()->title_property ?? null;
    if (empty($titleProperty)) {
        $titleProperty = 'Name';
    }

    $client = $connector->getConnection($connectionId);
    if (!$client instanceof Client) {
        throw new ConfigurationException('The configured connection is not a Notion connection, please select a SDK-Notion connection');
    }

    $title = $request->getPayload()->title ?? null;
    if (empty($title)) {
        return $response->badRequest('Provided title is empty');
    }

    try {
        $parent = new DatabaseParentId();
        $parent->setType('database_id');
        $parent->setDatabaseId($databaseId);

        $page = new Page();
        $page->setParent($parent);
        $page->setProperties(Record::fromArray([
            $titleProperty => [
                'title' => [
                    ['text' => ['content' => $title]],
                ],
            ],
        ]));

        $result = $client->page()->create($page);
    } catch (\Throwable $e) {
        $logger->error('Could not create Notion page: ' . $e->getMessage());
        return $response->internalServerError('Could not create page');
    }

    return $response->created([
        'success' => true,
        'id' => $result->getId(),
        'url' => $result->getUrl(),
    ]);
};
