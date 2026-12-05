<?php
/**
 * Create a record in an Airtable table
 *
 * Adds a new record to an Airtable table using the selected Airtable connection.
 *
 * ## Config
 * - `connection`: the Airtable connection
 * - `table`: base ID and table ID or table name separated by a slash, i.e. `appXXXXXXXXXXXXXX/Contacts`
 *
 * ## Request
 * - `fields` (required): object mapping the field names of the table to their values
 *
 * ```json
 * {"fields": {"Name": "Jane", "Email": "jane@example.com"}}
 * ```
 *
 * ## Response
 * `201` with `{"success": true, "id": "..."}` containing the ID of the new record. Returns `400` if no fields
 * are provided and `500` if Airtable rejects the record.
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
use SdkFabric\Airtable\Client;
use SdkFabric\Airtable\Record as AirtableRecord;
use SdkFabric\Airtable\RecordCollection;

return
#[Connection('connection', 'Connection', 'The Airtable connection used to create the record')]
#[Input('table', 'Table', 'text', 'Base ID and table ID or name separated by a slash, i.e. appXXXXXXXXXXXXXX/Contacts')]
function(ExecuteRequest $request, ExecuteContext $context, ConnectorInterface $connector, FactoryInterface $response, DispatcherInterface $dispatcher, LoggerInterface $logger) {
    $config = $context->getConfig();

    $connectionId = $config?->get('connection');
    $tableConfig = (string) $config?->get('table');
    if (empty($connectionId) || !str_contains($tableConfig, '/')) {
        throw new ConfigurationException('Missing connection or table, expected format "<base id>/<table>"');
    }

    [$baseId, $table] = explode('/', $tableConfig, 2);

    $client = $connector->getConnection($connectionId);
    if (!$client instanceof Client) {
        throw new ConfigurationException('The configured connection is not a Airtable connection, please select a SDK-Airtable connection');
    }

    $fields = $request->getPayload()->fields ?? null;
    if (!is_object($fields) && !is_array($fields)) {
        return $response->badRequest('Provided no fields');
    }

    $fields = (array) $fields;
    if (empty($fields)) {
        return $response->badRequest('Provided no fields');
    }

    try {
        $record = new AirtableRecord();
        $record->setFields(Record::fromArray($fields));

        $collection = new RecordCollection();
        $collection->setRecords([$record]);

        $result = $client->records()->create($baseId, $table, $collection);
    } catch (\Throwable $e) {
        $logger->error('Could not create Airtable record: ' . $e->getMessage());
        return $response->internalServerError('Could not create record');
    }

    $created = $result->getRecords()[0] ?? null;

    return $response->created([
        'success' => true,
        'id' => $created?->getId(),
    ]);
};
