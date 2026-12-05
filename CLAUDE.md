# Fusio Marketplace Actions

This repository contains every Fusio action that is published to the
[Fusio marketplace](https://www.fusio-project.org/marketplace). Anyone running Fusio locally can install these
actions into their instance. Docs: https://docs.fusio-project.org/docs/action/php_api

## Goal

Actions should solve **small, common, provider specific tasks** that a user configures instead of coding, for example
"create a GitHub issue", "send a message to Teams", "post a Slack message". The user picks an already configured
**connection** (e.g. Slack, Discord, Notion) in the action config form and the action performs the task. This makes
Fusio usable as an alternative to Zapier or n8n: operations are wired to actions, actions use connections.

## Repository layout

- `actions/*.php` - one file per action. **The filename (without `.php`) is the action name in the marketplace.**
  Only top-level `.php` files are deployed; subfolders are ignored.
- `deploy.php` - creates/updates and publishes each action through the marketplace API (class
  `Fusio.Adapter.Worker.Action.WorkerPHPLocal`, config `code` = the file contents). Needs `MARKETPLACE_CLIENT_ID` and
  `MARKETPLACE_CLIENT_SECRET`. Do not run it locally; CI does it.
- `.github/workflows/deploy.yml` - on push/PR runs PHPStan; the deploy job then runs `php deploy.php`. Every merged
  action goes live, so a broken file is a broken release.
- `phpstan.neon` - level 6 over `actions/`.
- `vendor/` - composer dependencies (`fusio/impl`), used for static analysis only.

## Action format (Worker-PHP-Local)

An action file is a PHP file that **returns a closure**. Actions run as `WorkerPHPLocal`, so they can use every
connection available in the Fusio instance.

```php
return function(ExecuteRequest $request, ExecuteContext $context, ConnectorInterface $connector, FactoryInterface $response, DispatcherInterface $dispatcher, LoggerInterface $logger) { ... };
```

The six parameters, always in this order, are:

| Param | Type | Use |
|---|---|---|
| `$request` | `Fusio\Worker\ExecuteRequest` | `getArguments()` (path/query `Record`: `get`, `getOrDefault`, `containsKey`, `getAll`), `getPayload()` (JSON body, fields as properties, e.g. `$payload->title ?? null`), `getContext()` (HTTP method/headers, null outside HTTP) |
| `$context` | `Fusio\Worker\ExecuteContext` | `getConfig()` (the action config form values), `getUser()`, `getApp()`, `getOperationId()`, `getBaseUrl()`, `getTenantId()`, `getAction()` |
| `$connector` | `Fusio\Engine\ConnectorInterface` | `getConnection(string\|int $nameOrId)` returns the client of a connection |
| `$response` | `Fusio\Engine\Response\FactoryInterface` | `ok`, `created`, `accepted`, `noContent`, `build($status, $headers, $body)`, `proxy`, and the error helpers `badRequest`, `forbidden`, `notFound`, `conflict`, `gone`, `internalServerError`, `notImplemented` (take a string message) |
| `$dispatcher` | `Fusio\Engine\DispatcherInterface` | `dispatch(string $event, mixed $payload)` |
| `$logger` | `Psr\Log\LoggerInterface` | PSR-3 logging |

Always **return** a response built through `$response`.

### Action configuration (the form shown to the user)

Config fields are declared with attributes placed on the closure (`return` then attributes then `function`). They are
in `Fusio\Engine\Form\Attribute\`:

- `#[Connection(name, title, help)]` - connection picker
- `#[Input(name, title, type = 'text', help)]`
- `#[Select(name, title, options, help)]`
- `#[TextArea(name, title, mode, help)]`
- `#[Checkbox(name, title, help)]`

Others exist (`Action`, `Agent`, `Collection`, `Map`, `TypeAPI`, `TypeSchema`); check
`vendor/fusio/engine/src/Form/Attribute/`. Read values with `$context->getConfig()?->get('name')`.

Never hardcode a connection name such as `'App'`; always let the user choose it with `#[Connection]`.

**Each attribute class can only be used once per action** (they are not repeatable, PHPStan reports an error and
PHP throws at runtime). So an action has at most one `#[Connection]`, one `#[Input]`, one `#[TextArea]` and so on. If
more values are needed, combine them in one field (i.e. `Airtable-CreateRecord` takes `<base id>/<table>`) or read
them from the request payload.

## Connections

Provider connections come from the adapter in `..\fusio-adapter\fusio-adapter-sdkfabric` (package
`fusio/adapter-sdkfabric`), which wraps the [SDK Fabric](https://sdk-fabric.org/) clients (`sdkfabric/*`). Each
connection's `getConnection()` returns a typed SDK client:

| Connection name | Client returned |
|---|---|
| `SDK-Airtable` | `SdkFabric\Airtable\Client` |
| `SDK-Discord` | `SdkFabric\Discord\Client` |
| `SDK-Notion` | `SdkFabric\Notion\Client` |
| `SDK-OpenAI` | `SdkFabric\Openai\Client` |
| `SDK-Twitter` | `SdkFabric\Twitter\Client` |
| `SDK-Slack` | `SdkFabric\Slack\Client` |
| `SDK-Twilio` | `SdkFabric\Twilio\Client` |
| `SDK-Starwars` | `SdkFabric\Starwars\Client` (demo) |

Fusio core also ships generic connections: SQL (`Doctrine\DBAL\Connection`), HTTP (`GuzzleHttp\Client`), MongoDB, Elasticsearch, Redis, SMTP, etc. Use HTTP for providers without an SDK Fabric client.

Known SDK problems (SDK Fabric packages, `sdkfabric/*` v0.1.0): `sdkfabric/twilio` has a syntax error in
`src/Client.php` (stray `}}`) and `sdkfabric/slack` fails to load `BotProfileIcons.php` (the property `$image` is
declared three times). Slack actions only work with a fixed SDK release, and no Twilio action exists until the
SDK is fixed, because PHPStan cannot analyse it.

Known adapter state (as of writing): `Slack` and `Twilio` classes exist but are not registered in the adapter's
`resources/container.php`, and `Slack` still uses Twitter's OAuth URLs. Fix these in the adapter, not in actions.

To discover an SDK's API, read the client under `fusio-adapter-sdkfabric/vendor/sdkfabric/<provider>/src/`:
`Client.php` exposes tags (e.g. `$client->chat()`), tags contain operations, operations take request model classes
with setters.

## Action metadata (summary and description)

The marketplace listing's summary and description are read from a **docblock that directly follows the opening
`<?php` tag** of the action file (`deploy.php` parses it, see `parseActionMeta()`):

```php
<?php
/**
 * Post a message to a Slack channel
 *
 * Sends the `text` from the request payload to the configured Slack channel using the selected Slack connection.
 *
 * ## Request
 * - `text` (required): the message
 * - `channel` (optional): overrides the channel from the config
 */
```

- The **first non-empty line is the summary**: short, one line, no markdown, describes what the action does.
- **Everything after it is the description**: a detailed explanation of the logic, markdown allowed (lists, code,
  headings). Describe required config fields, the request payload and the response.
- The leading `*` and one space are stripped, further indentation is kept for markdown.
- The docblock must be the first thing after `<?php`, and the text must not contain `*/`.
- A missing docblock or empty summary makes `deploy.php` skip the action with an error, so every action needs one.
- Summary and description are updated on every deploy; the version only changes on a git tag (see below).

## Deploy and versions

Pushing a commit only creates/updates the action code (not live). Pushing a git tag `vX.Y.Z` sets version `X.Y.Z` on
every action and publishes them, making them installable from the marketplace.

## Conventions

- File name: `<Provider>-<Verb><Object>.php` in PascalCase, e.g. `Slack-PostMessage.php`, `Notion-CreatePage.php`,
  `Discord-CreateMessage.php`. Names are global in the marketplace, keep them unique.
- Every action file starts with the summary/description docblock described above.
- One action does one task. Input comes from `$request->getPayload()` (and arguments); static settings from config.
- Validate input and return `badRequest` with a clear message when required fields are missing.
- Catch SDK exceptions (`SdkFabric\<Provider>\ErrorException`, `Sdkgen\Client\Exception\ClientException`), log with
  `$logger->error(...)` and return a sensible error response. Never leak tokens.
- Use only the `$response` helpers; return JSON bodies like `{"success": true, ...}`.
- Do not declare top-level named functions with generic names (they share a global namespace when loaded); prefer
  inline closures or well-prefixed names.
- The user can select any connection, so check the client after `getConnection()` with
  `if (!$client instanceof Client)` and throw a `Fusio\Engine\Exception\ConfigurationException` which names the
  expected connection. This also gives PHPStan the type, no `@var` docblock is needed.
- Keep the Apache-2.0 spirit: no secrets, no external side effects at load time.

## Existing actions

`Slack-PostMessage`, `Discord-CreateMessage`, `Notion-CreatePage`, `Airtable-CreateRecord`,
`OpenAI-CreateCompletion`, `Twitter-CreateTweet` use SDK Fabric connections. `SQL-InsertRow`, `BulkInsert`,
`PHPSQLSelectTable`, `SimpleTableUpdate` are generic SQL demos.

## Verifying changes

- `vendor/bin/phpstan analyse` (level 6) must pass. Provider SDK packages must be installed for it to resolve types;
  if a needed `sdkfabric/*` package is missing from `composer.json`, add it to `require-dev`.
- `php -l actions/<File>.php` for a quick syntax check.
- PHPStan does not execute SDK code. To test behaviour, run the closure with a stub `ConnectorInterface` returning a
  real SDK client whose Guzzle client (`ClientAbstract::$httpClient`, protected, set via reflection) uses a
  `MockHandler`. Check the outgoing request body and the action response for the success, validation and error paths.

## Creating a new action

Use the `create-action` skill (`.claude/skills/create-action/SKILL.md`).
