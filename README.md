# Fusio Marketplace Actions

This repository contains the actions that are published to the [Fusio marketplace](https://www.fusio-project.org/marketplace).
Every user who runs [Fusio](https://www.fusio-project.org/) locally can browse the marketplace and install these
actions into their own instance.

## What is an action?

In Fusio an *action* contains the logic behind an API operation. The actions in this repository are small, reusable
building blocks which solve one common task, for example:

- create an issue at GitHub
- send a message to Slack, Discord or Teams
- create a page in Notion
- insert a row into a database

Most actions work with a **connection**. A connection stores the credentials for a provider (GitHub, Slack, a SQL
database, ...) and is configured once in Fusio. When you install an action you simply select the connection it should
use, and the action executes its task. This way you can build an API without writing code, and use Fusio as an
alternative to tools like Zapier or n8n.

The provider connections are provided by the [Fusio SDK Fabric adapter](https://github.com/apioo/fusio-adapter-sdkfabric),
which wraps the clients of [SDK Fabric](https://sdk-fabric.org/).

## Using an action

1. Open the marketplace in your Fusio backend (or at https://www.fusio-project.org/marketplace)
2. Install the action you want to use
3. Create a connection for the provider, if you do not have one yet
4. Create an operation, select the action and choose the connection in the action config

More information about actions can be found in the [documentation](https://docs.fusio-project.org/docs/action/php_api).

## Repository structure

| Path | Description |
|---|---|
| `actions/` | One PHP file per action. The file name (without `.php`) is the action name in the marketplace |
| `deploy.php` | Uploads every action to the marketplace, executed by the CI |
| `.github/workflows/deploy.yml` | Runs static analysis and deploys the actions |
| `CLAUDE.md` | Project description and conventions for AI assistants |
| `.claude/skills/create-action/` | Skill which helps to create a new action |

## Contributing an action

To contribute an action to the Fusio standard library you can directly create a pull request at this repository.
You can also register an account at the [marketplace](https://www.fusio-project.org/marketplace) and publish the
action under your own account.

An action is a PHP file in the `actions/` folder which returns a closure:

```php
<?php
/**
 * Short one line summary of the action
 *
 * A longer description of the action logic, **markdown** is supported.
 */

use Fusio\Engine\ConnectorInterface;
use Fusio\Engine\DispatcherInterface;
use Fusio\Engine\Form\Attribute\Connection;
use Fusio\Engine\Response\FactoryInterface;
use Fusio\Worker\ExecuteContext;
use Fusio\Worker\ExecuteRequest;
use Psr\Log\LoggerInterface;

return
#[Connection('connection', 'Connection', 'The connection used by this action')]
function(ExecuteRequest $request, ExecuteContext $context, ConnectorInterface $connector, FactoryInterface $response, DispatcherInterface $dispatcher, LoggerInterface $logger) {
    $client = $connector->getConnection($context->getConfig()?->get('connection'));

    // ...

    return $response->ok(['success' => true]);
};
```

Guidelines:

- Name the file `<Provider>-<Verb><Object>.php`, i.e. `Slack-PostMessage.php`
- One action solves one task
- The first docblock contains the summary (first line) and the description (rest, markdown). It is used for the
  marketplace listing and is required
- The connection is selected by the user through the `#[Connection]` attribute, never hardcode a connection name
- Always return a response through the `$response` factory
- Describe the available methods: [PHP action API](https://docs.fusio-project.org/docs/action/php_api)

If you use [Claude Code](https://claude.com/claude-code) you can run the `create-action` skill, which guides you
through the whole process.

Before opening a pull request run the static analysis:

    composer install
    vendor/bin/phpstan analyse

## Releases

Every push runs the static analysis. A push to a branch only uploads the code of the actions, they are not live yet.
To release, push a git tag with a semantic version:

    git tag v1.2.0
    git push origin v1.2.0

The CI then sets the version `1.2.0` on all actions and publishes them, so users can install them from the marketplace.

## License

Apache-2.0
