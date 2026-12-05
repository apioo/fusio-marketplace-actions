---
name: create-action
description: Create a new provider-specific Fusio marketplace action (e.g. send a Slack message, create a Notion page) in actions/ that uses a user-selected SDK connection. Use when asked to add, write or contribute an action.
---

# Create a Fusio marketplace action

Goal: add one file `actions/<Provider>-<Verb><Object>.php` that performs one small task through a connection the user
selects in the action config. Read `CLAUDE.md` first for the action format and conventions.

## Steps

1. **Clarify** (ask only if unclear): provider, the single task, which inputs come from the request payload vs. the
   action config.
2. **Pick the connection.** Check the table in `CLAUDE.md` and `..\fusio-adapter\fusio-adapter-sdkfabric\src\Connection\`.
   - SDK Fabric connection exists: use it.
   - Otherwise use the generic HTTP connection (`GuzzleHttp\Client`) and document the base URL/auth the user must set.
   - If the connection class is missing/unregistered in the adapter, say so; do not work around it in the action.
3. **Read the SDK.** Open `..\fusio-adapter\fusio-adapter-sdkfabric\vendor\sdkfabric\<provider>\src\`:
   `Client.php` (tags), `<Name>Tag.php` (operations and their signatures), and the request/response model classes
   (setters, required fields). Never guess method names.
4. **Check dependencies.** The SDK package must be in this repo's `vendor/` for PHPStan (`vendor/sdkfabric/<provider>`).
   If not, add `"sdkfabric/<provider>": "<version from the adapter's composer.json>"` to `require-dev` in
   `composer.json` and run `composer update sdkfabric/<provider>`.
5. **Write the file** using the template below, starting with the summary/description docblock (see below).
6. **Verify**: `php -l actions/<File>.php` and `vendor/bin/phpstan analyse` (run `vendor/bin/phpstan clear-result-cache`
   first if a freshly installed package is reported as unknown). Fix all errors. Then run the action with a stub
   connector and a Guzzle `MockHandler` on the SDK client (see `CLAUDE.md`, "Verifying changes") and check the
   outgoing request plus the success, validation and API error paths. PHPStan alone does not catch SDK classes
   which fail to load. If the SDK itself is broken, do not work around it in the action: remove the action and report
   the SDK bug.
7. **Summarize** for the user: file name, connection type needed, config fields, expected request payload, response shape.

## Template

```php
<?php
/**
 * Post a message to a Slack channel
 *
 * Sends the `text` from the request payload to a Slack channel using the selected Slack connection.
 *
 * ## Config
 * - `connection`: the Slack connection
 * - `channel`: default channel ID, can be overridden by the payload
 *
 * ## Request
 * - `text` (required): the message text
 * - `channel` (optional): channel ID overriding the config
 *
 * ## Response
 * `200` with `{"success": true}` or `400`/`500` with an error message.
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
#[Input('channel', 'Channel', 'text', 'Default channel ID, can be overridden by the request payload')]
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

        $result = $client->chat()->postMessage($message);
    } catch (\Throwable $e) {
        $logger->error('Could not post Slack message: ' . $e->getMessage());
        return $response->internalServerError('Could not post message');
    }

    return $response->ok([
        'success' => true,
        'message' => 'Message successfully posted',
    ]);
};
```

(Verify `setText` etc. against the actual model class before using; the template illustrates the shape only.)

## Summary and description docblock

The docblock must directly follow `<?php`. It becomes the marketplace listing:

- **First non-empty line = summary**: one short line, plain text, what the action does.
- **Rest = description**: detailed explanation of the logic in markdown (config fields, request payload, response,
  error cases). Write it for a user who decides whether to install the action.
- Never put `*/` inside the text. Missing docblock or summary makes the deploy skip the action with an error.

## Rules checklist

- Starts with the summary/description docblock right after `<?php`.

- Returns a closure with exactly the six standard parameters, in order.
- Connection chosen via `#[Connection]`, never hardcoded.
- Each attribute class used at most once (`#[Input]` is not repeatable); combine or move extra values to the payload.
- Config via attributes (`Input`, `Select`, `TextArea`, `Checkbox`), read with `$context->getConfig()?->get(...)`.
- Runtime data via `$request->getPayload()` / `getArguments()`; validate, return `badRequest` on bad input.
- SDK/network failures caught, logged, returned through `$response`; no secrets in logs or responses.
- Every code path returns a `$response->...` result.
- File name is PascalCase and unique, only top-level in `actions/` (subfolders are not deployed).
- No top-level helper functions with generic names.
- PHPStan level 6 passes. Do not run `deploy.php`; CI publishes on merge.
