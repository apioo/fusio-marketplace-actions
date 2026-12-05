<?php
/**
 * Generate a text completion with OpenAI
 *
 * Sends a prompt to an OpenAI chat model using the selected OpenAI connection and returns the generated answer.
 *
 * ## Config
 * - `connection`: the OpenAI connection
 * - `model`: the model name, defaults to `gpt-4o-mini`
 * - `system_prompt`: optional instruction which is sent as system message before every prompt
 *
 * ## Request
 * - `prompt` (required): the user prompt
 *
 * ## Response
 * `200` with `{"success": true, "content": "...", "model": "..."}`. Returns `400` if the prompt is missing and
 * `500` if OpenAI fails.
 */

use Fusio\Engine\ConnectorInterface;
use Fusio\Engine\DispatcherInterface;
use Fusio\Engine\Exception\ConfigurationException;
use Fusio\Engine\Form\Attribute\Connection;
use Fusio\Engine\Form\Attribute\Input;
use Fusio\Engine\Form\Attribute\TextArea;
use Fusio\Engine\Response\FactoryInterface;
use Fusio\Worker\ExecuteContext;
use Fusio\Worker\ExecuteRequest;
use Psr\Log\LoggerInterface;
use SdkFabric\Openai\Client;
use SdkFabric\Openai\CompletionMessageSystem;
use SdkFabric\Openai\CompletionMessageUser;
use SdkFabric\Openai\CompletionRequest;

return
#[Connection('connection', 'Connection', 'The OpenAI connection used to generate the completion')]
#[Input('model', 'Model', 'text', 'The model name, defaults to "gpt-4o-mini"')]
#[TextArea('system_prompt', 'System prompt', 'text', 'Optional instruction which is sent before every prompt')]
function(ExecuteRequest $request, ExecuteContext $context, ConnectorInterface $connector, FactoryInterface $response, DispatcherInterface $dispatcher, LoggerInterface $logger) {
    $config = $context->getConfig();

    $connectionId = $config?->get('connection');
    if (empty($connectionId)) {
        throw new ConfigurationException('Missing connection');
    }

    $model = $config?->get('model');
    if (empty($model)) {
        $model = 'gpt-4o-mini';
    }

    $client = $connector->getConnection($connectionId);
    if (!$client instanceof Client) {
        throw new ConfigurationException('The configured connection is not a OpenAI connection, please select a SDK-OpenAI connection');
    }

    $prompt = $request->getPayload()->prompt ?? null;
    if (empty($prompt)) {
        return $response->badRequest('Provided prompt is empty');
    }

    $messages = [];

    $systemPrompt = $config?->get('system_prompt');
    if (!empty($systemPrompt)) {
        $system = new CompletionMessageSystem();
        $system->setRole('system');
        $system->setContent($systemPrompt);
        $messages[] = $system;
    }

    $user = new CompletionMessageUser();
    $user->setRole('user');
    $user->setContent($prompt);
    $messages[] = $user;

    try {
        $completion = new CompletionRequest();
        $completion->setModel($model);
        $completion->setMessages($messages);

        $result = $client->completions()->create($completion);
    } catch (\Throwable $e) {
        $logger->error('Could not create OpenAI completion: ' . $e->getMessage());
        return $response->internalServerError('Could not create completion');
    }

    $choice = $result->getChoices()[0] ?? null;

    return $response->ok([
        'success' => true,
        'content' => $choice?->getMessage()?->getContent(),
        'model' => $result->getModel(),
    ]);
};
