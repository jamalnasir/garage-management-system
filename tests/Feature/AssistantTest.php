<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Ai\AiException;
use App\Ai\AiReply;
use App\Ai\AnthropicModel;
use App\Ai\Assistant;
use App\Ai\OpenAiCompatibleModel;
use App\Ai\Providers;
use App\Ai\TextModel;
use App\Mail\EstimateReady;
use App\Models\AiUsage;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\Service;
use App\Models\User;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Stand in for the provider: answers in order and remembers what it was asked.
     *
     * @param  list<string|AiException>  $answers
     */
    private function fakeModel(array $answers): object
    {
        $model = new class($answers) implements TextModel
        {
            /** @var list<array{instructions: string, question: string}> */
            public array $asked = [];

            public function __construct(private array $answers) {}

            public function reply(string $instructions, string $question, int $maxTokens = 2000): AiReply
            {
                $this->asked[] = compact('instructions', 'question');
                $answer = array_shift($this->answers);

                if ($answer instanceof AiException) {
                    throw $answer;
                }

                return new AiReply($answer, 'test-model', 120, 45);
            }
        };

        $this->app->instance('ai.model', $model);
        config(['garage.ai_provider' => 'anthropic']);

        return $model;
    }

    public function test_the_assistant_is_off_until_a_provider_and_key_are_set(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->create();
        JobCardItem::factory()->labour()->for($jobCard)->create();

        $this->assertFalse(app(Assistant::class)->isOn());
        $this->assertNull(Providers::make());

        $this->actingAs($advisor)
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertDontSee('Suggest work')
            ->assertDontSee('Draft with the assistant')
            ->assertSee('In plain words, for the customer');

        $this->actingAs($advisor)
            ->post("/job-cards/{$jobCard->number}/suggested-work")
            ->assertSessionHasErrors(['assistant' => 'The assistant is not set up. The owner can connect a provider in Settings.']);

        // A provider with no key is still off, and says what is missing.
        config(['garage.ai_provider' => 'deepseek']);
        $this->assertSame('DEEPSEEK_API_KEY is not set on the server.', Providers::missing());

        config(['services.ai.deepseek.key' => 'test-key']);
        $this->assertNull(Providers::missing());
        $this->assertSame('deepseek-chat', Providers::model());
        $this->assertInstanceOf(OpenAiCompatibleModel::class, Providers::make());

        // OpenAI has no usual model, so one must be entered.
        config(['garage.ai_provider' => 'openai', 'services.ai.openai.key' => 'test-key']);
        $this->assertSame('Enter a model name.', Providers::missing());

        config(['garage.ai_provider' => 'anthropic', 'services.ai.anthropic.key' => 'test-key']);
        $this->assertSame('claude-opus-5-6', Providers::model());
        $this->assertInstanceOf(AnthropicModel::class, Providers::make());

        config(['garage.ai_provider' => 'custom', 'services.ai.custom.url' => null]);
        $this->assertSame('AI_CUSTOM_URL is not set on the server.', Providers::missing());
    }

    public function test_work_is_suggested_from_the_complaint_using_only_the_price_list(): void
    {
        $advisor = User::factory()->create();
        $pads = Service::factory()->create(['name' => 'Front brake pad replacement', 'price' => 9000]);
        $fluid = Service::factory()->create(['name' => 'Brake fluid change', 'price' => 4000]);
        Service::factory()->create(['name' => 'Retired job', 'is_active' => false]);

        $jobCard = JobCard::factory()->create(['complaint' => 'Grinding noise from the front when braking.']);
        $customer = $jobCard->customer;

        $model = $this->fakeModel(["Here you go:\n```json\n".json_encode([
            'services' => [
                ['id' => $pads->id, 'reason' => 'Grinding under braking usually means worn pads.'],
                ['id' => 99999, 'reason' => 'Not on the list.'],
                ['id' => $fluid->id, 'reason' => 'Often due at the same time.'],
            ],
            'checks' => ['Measure pad thickness on both front wheels.'],
        ])."\n```"]);

        $this->actingAs($advisor)
            ->post("/job-cards/{$jobCard->number}/suggested-work")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $suggested = $jobCard->refresh()->suggested_work;

        $this->assertSame([$pads->id, $fluid->id], array_column($suggested['services'], 'id'));
        $this->assertSame(['Measure pad thickness on both front wheels.'], $suggested['checks']);

        // The provider saw the complaint and the price list, and nothing that identifies the customer.
        $sent = $model->asked[0]['question'];
        $this->assertStringContainsString('Grinding noise from the front', $sent);
        $this->assertStringContainsString("{$pads->id}: Front brake pad replacement", $sent);
        $this->assertStringNotContainsString('Retired job', $sent);
        $this->assertStringNotContainsString($customer->name, $sent);
        $this->assertStringNotContainsString($customer->phone, $sent);

        $this->actingAs($advisor)
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('Drafted by the assistant')
            ->assertSee('Grinding under braking usually means worn pads.')
            ->assertSee('Measure pad thickness on both front wheels.');

        // Adding one uses the ordinary price-list route, and it then shows as added.
        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/services", ['service_id' => $pads->id])->assertSessionHasNoErrors();
        $this->actingAs($advisor)->get("/job-cards/{$jobCard->number}")->assertSee('On the estimate');

        $this->actingAs($advisor)->delete("/job-cards/{$jobCard->number}/suggested-work")->assertRedirect();
        $this->assertNull($jobCard->refresh()->suggested_work);

        $usage = AiUsage::sole();
        $this->assertSame(['Suggest work', 'anthropic', 120, 45], [$usage->feature, $usage->provider, $usage->input_tokens, $usage->output_tokens]);
        $this->assertSame($advisor->id, $usage->user_id);
    }

    public function test_an_unreadable_answer_or_a_provider_failure_is_shown_and_changes_nothing(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->create();

        $this->fakeModel(['I am not sure what you mean.', new AiException('DeepSeek is busy or the account is out of credit. Try again in a minute.')]);

        $this->actingAs($advisor)
            ->post("/job-cards/{$jobCard->number}/suggested-work")
            ->assertSessionHasErrors(['assistant' => 'The assistant answered in a form that could not be read. Try again.']);

        $this->actingAs($advisor)
            ->post("/job-cards/{$jobCard->number}/suggested-work")
            ->assertSessionHasErrors(['assistant' => 'DeepSeek is busy or the account is out of credit. Try again in a minute.']);

        $this->assertNull($jobCard->refresh()->suggested_work);
    }

    public function test_the_estimate_explanation_is_a_draft_until_staff_save_it(): void
    {
        $advisor = User::factory()->create();
        $jobCard = JobCard::factory()->create(['complaint' => 'Grinding when braking.']);

        $this->fakeModel(['Your front brake pads are worn down to the metal, which is the grinding you hear.']);

        // Nothing to explain yet.
        $this->actingAs($advisor)->post("/job-cards/{$jobCard->number}/estimate/summary/draft")->assertSessionHasErrors('assistant');

        JobCardItem::factory()->labour()->for($jobCard)->create(['description' => 'Front brake pad replacement', 'unit_price' => 9000]);

        $this->actingAs($advisor)
            ->post("/job-cards/{$jobCard->number}/estimate/summary/draft")
            ->assertSessionHas('summary_draft', 'Your front brake pads are worn down to the metal, which is the grinding you hear.');

        // Drafting saves nothing and the customer sees nothing.
        $this->assertNull($jobCard->refresh()->estimate_summary);

        $this->actingAs($advisor)
            ->withSession(['summary_draft' => 'Your front brake pads are worn.'])
            ->get("/job-cards/{$jobCard->number}")
            ->assertOk()
            ->assertSee('Draft from the assistant, not saved yet')
            ->assertSee('Your front brake pads are worn.');

        $this->actingAs($advisor)
            ->put("/job-cards/{$jobCard->number}/estimate/summary", ['estimate_summary' => 'Your front brake pads are worn. We recommend replacing them now.'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Your front brake pads are worn. We recommend replacing them now.', $jobCard->refresh()->estimate_summary);

        $this->get(EstimateReady::link($jobCard))->assertOk()->assertSee('In plain words')->assertSee('We recommend replacing them now.');

        $this->actingAs($advisor)->put("/job-cards/{$jobCard->number}/estimate/summary", ['estimate_summary' => ''])->assertSessionHasNoErrors();
        $this->assertNull($jobCard->refresh()->estimate_summary);

        $this->actingAs(User::factory()->technician()->create())->post("/job-cards/{$jobCard->number}/estimate/summary/draft")->assertForbidden();
    }

    public function test_a_complaint_reply_is_drafted_with_the_name_added_afterwards(): void
    {
        $advisor = User::factory()->create();
        $customer = Customer::factory()->create(['name' => 'Fay Waelchi', 'email' => 'fay@example.test']);

        $complaint = new Complaint(['details' => 'The brakes still squeal after the pads were changed.', 'received_on' => today()]);
        $complaint->customer()->associate($customer);
        $complaint->save();

        $model = $this->fakeModel(["Hello [name],\n\nThank you for telling us about the squeal.\n\nGarage"]);

        $this->actingAs($advisor)->get("/complaints/{$complaint->id}")->assertOk()->assertSee('Draft a reply');

        $this->actingAs($advisor)
            ->post("/complaints/{$complaint->id}/reply-draft")
            ->assertRedirect("/complaints/{$complaint->id}")
            ->assertSessionHas('reply_draft', "Hello Fay,\n\nThank you for telling us about the squeal.\n\nGarage");

        $this->assertStringNotContainsString('Fay', $model->asked[0]['question']);
        $this->assertStringNotContainsString('fay@example.test', $model->asked[0]['question']);
        $this->assertStringContainsString('still squeal', $model->asked[0]['question']);

        // The draft is not stored on the complaint.
        $this->assertTrue($complaint->refresh()->isOpen());
        $this->assertNull($complaint->resolution);
    }

    public function test_an_openai_compatible_provider_is_called_in_the_chat_format(): void
    {
        Http::fake([
            'api.deepseek.com/*' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [['message' => ['role' => 'assistant', 'content' => ' A plain answer. ']]],
                'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 8],
            ]),
        ]);

        $model = new OpenAiCompatibleModel('DeepSeek', 'https://api.deepseek.com/', 'secret-key', 'deepseek-chat');
        $reply = $model->reply('Be brief.', 'What is wrong?', 500);

        $this->assertSame(['A plain answer.', 'deepseek-chat', 30, 8], [$reply->text, $reply->model, $reply->inputTokens, $reply->outputTokens]);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.deepseek.com/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer secret-key')
            && $request['model'] === 'deepseek-chat'
            && $request['max_tokens'] === 500
            && $request['messages'][0] === ['role' => 'system', 'content' => 'Be brief.']
            && $request['messages'][1] === ['role' => 'user', 'content' => 'What is wrong?']);
    }

    public function test_openai_gets_the_newer_length_field_and_a_keyless_local_model_sends_no_key(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]])]);

        config(['garage.ai_provider' => 'openai', 'garage.ai_model' => 'some-model', 'services.ai.openai.key' => 'k']);
        Providers::make()->reply('a', 'b', 300);

        config(['garage.ai_provider' => 'custom', 'garage.ai_model' => 'llama', 'services.ai.custom.url' => 'http://localhost:11434/v1', 'services.ai.custom.key' => null]);
        Providers::make()->reply('a', 'b', 300);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.openai.com/v1/chat/completions'
            && $request['max_completion_tokens'] === 300 && ! isset($request['max_tokens']));
        Http::assertSent(fn (Request $request) => $request->url() === 'http://localhost:11434/v1/chat/completions'
            && ! $request->hasHeader('Authorization') && $request['model'] === 'llama');
    }

    public function test_provider_errors_become_messages_staff_can_act_on(): void
    {
        $model = new OpenAiCompatibleModel('OpenAI', 'https://api.openai.com/v1', 'bad', 'gpt-x');

        $expected = [
            401 => 'OpenAI did not accept the API key.',
            404 => 'OpenAI does not know the model "gpt-x". Check the model name in Settings.',
            429 => 'OpenAI is busy or the account is out of credit. Try again in a minute.',
        ];

        $answers = Http::sequence();

        foreach (array_keys($expected) as $status) {
            $answers->push(['error' => ['message' => 'nope']], $status);
        }

        Http::fake(['*' => $answers->push(['choices' => [['message' => ['content' => '']]]])]);

        foreach ($expected as $status => $message) {
            try {
                $model->reply('a', 'b');
                $this->fail('No exception for '.$status);
            } catch (AiException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }

        $this->expectExceptionMessage('OpenAI sent back an empty answer. Try again.');
        $model->reply('a', 'b');
    }

    public function test_claude_is_called_through_anthropics_library(): void
    {
        $sent = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'id' => 'msg_01', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6',
                'content' => [
                    ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
                    ['type' => 'text', 'text' => 'Worn pads are the likely cause.'],
                ],
                'stop_reason' => 'end_turn', 'stop_sequence' => null,
                'usage' => ['input_tokens' => 210, 'output_tokens' => 14],
            ])),
        ]));
        $stack->push(Middleware::history($sent));

        $client = new Client(apiKey: 'test-key', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]);
        $reply = (new AnthropicModel($client, 'claude-opus-5-6'))->reply('Be brief.', 'What is wrong?', 500);

        $this->assertSame(['Worn pads are the likely cause.', 'claude-opus-5-6', 210, 14], [$reply->text, $reply->model, $reply->inputTokens, $reply->outputTokens]);

        $request = $sent[0]['request'];
        $body = json_decode((string) $request->getBody(), true);

        $this->assertStringEndsWith('/v1/messages', $request->getUri()->getPath());
        $this->assertSame('Bearer test-key', $request->getHeaderLine('Authorization'));
        $this->assertSame('claude-opus-5-6', $body['model']);
        $this->assertSame(500, $body['max_tokens']);
        $this->assertSame('Be brief.', $body['system']);
        $this->assertSame('low', $body['output_config']['effort']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
    }

    public function test_a_refusal_from_claude_is_reported_plainly(): void
    {
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'id' => 'msg_02', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'content' => [],
                'stop_reason' => 'refusal', 'stop_sequence' => null, 'usage' => ['input_tokens' => 10, 'output_tokens' => 0],
            ])),
        ]));

        $client = new Client(apiKey: 'test-key', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]);

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('The assistant declined to answer this one. Write it by hand.');

        (new AnthropicModel($client, 'claude-opus-5-6'))->reply('a', 'b');
    }

    public function test_the_owner_chooses_the_provider_in_settings(): void
    {
        $owner = User::factory()->owner()->create();
        $settings = [
            'name' => 'Garage', 'timezone' => 'UTC', 'currency' => 'USD', 'invoice_title' => 'Invoice', 'tax_label' => 'Tax', 'tax_rate' => '0',
            'service_interval_months' => '6', 'warranty_months' => '6', 'estimate_valid_days' => '14', 'payment_reminder_days' => '7',
            'service_reminder_days' => '14', 'workday_hours' => '8', 'booking_opens' => '08:00', 'booking_closes' => '17:00', 'customer_updates' => 'off',
        ];

        $this->actingAs($owner)->get('/settings')->assertOk()->assertSee('Anthropic (Claude)')->assertSee('DeepSeek')->assertSee('OpenAI');

        $this->actingAs($owner)->put('/settings', [...$settings, 'ai_provider' => 'made-up'])->assertSessionHasErrors('ai_provider');

        $this->actingAs($owner)->put('/settings', [...$settings, 'ai_provider' => 'deepseek', 'ai_model' => ''])->assertSessionHasNoErrors();

        $this->assertSame('deepseek', config('garage.ai_provider'));
        $this->actingAs($owner)->get('/settings')->assertOk()->assertSee('Not ready: DEEPSEEK_API_KEY is not set on the server.');

        // Leaving the field out, as older forms do, means off.
        $this->actingAs($owner)->put('/settings', $settings)->assertSessionHasNoErrors();
        $this->assertSame('off', config('garage.ai_provider'));
    }
}
