<?php namespace Aero\Workspaces\Tests;

use Aero\Workspaces\Classes\AgentChat;
use Aero\Workspaces\Classes\AgentRunner;
use Aero\Workspaces\Classes\MiaDesk;
use Aero\Workspaces\Classes\PanelMap;
use Aero\Workspaces\Classes\Reply;
use Aero\Workspaces\Classes\SessionPlan;
use Aero\Workspaces\Models\ChatSession;
use Aero\Workspaces\Models\Message;
use Aero\Workspaces\Models\Skill;
use Aero\Workspaces\Models\Staff;
use PluginTestCase;

require_once __DIR__ . '/FakeLlm.php';
require_once __DIR__ . '/BillingTest.php'; // FakeLedger

/** Un solo chat con Mia para el globo del panel y la app: opciones, fichas, plan, pantalla y aislamiento. */
class MiaDeskTest extends PluginTestCase
{
    protected function agent(string $slug, array $tools, bool $boss = false): Staff
    {
        $s = new Staff();
        $s->fill(['name' => ucfirst($slug), 'slug' => $slug, 'role' => 'Rol', 'kind' => 'ai', 'rarity' => 'sr', 'category' => 'automatizacion', 'is_active' => true, 'is_orchestrator' => $boss, 'system_prompt' => "Eres {$slug}."]);
        $s->save();
        $s->skills()->attach(Skill::create(['kind' => 'official', 'name' => "S {$slug}", 'slug' => "s-{$slug}", 'description' => 'x', 'body' => 'x', 'tools' => $tools])->id);

        return $s->fresh('skills');
    }

    protected function boss(): Staff
    {
        Staff::query()->update(['is_orchestrator' => false]);

        return $this->agent('jefa', ['workspaces_team', 'plan_update'], true);
    }

    protected function ask(Staff $boss, FakeLlm $llm, int $tenantId = 1, ?array $screen = null): Message
    {
        AgentChat::send($tenantId, 1, $boss->slug, 'Hola', false, AgentChat::NEW_SESSION, $screen);
        $reply = Message::where('tenant_id', $tenantId)->where('role', 'assistant')->orderByDesc('id')->first();
        AgentRunner::run($reply, $llm);

        return $reply->fresh();
    }

    public function testReplySeparatesOptionsAndAgentsFromText(): void
    {
        $this->agent('ana', ['workspaces_tasks']);
        $p = Reply::parse("Listo.\n\n>> agente: ana | Lo dibuja\n>> agente: fantasma | No existe\n**>> opciones: Sí, hazlo | Ver costo | Sí, hazlo**");

        $this->assertSame('Listo.', $p['text']);
        $this->assertSame(['Sí, hazlo', 'Ver costo'], $p['options']);
        $this->assertSame([['slug' => 'ana', 'reason' => 'Lo dibuja']], $p['agents']);
        $this->assertSame($p['options'], Reply::parse('x' . Reply::trailer($p))['options'], 'Ida y vuelta');
    }

    public function testChatOffersOptionsAndHireableAgents(): void
    {
        $this->agent('ana', ['workspaces_tasks']);
        $boss = $this->boss();
        $this->ask($boss, new FakeLlm([['text' => "Te ayudo.\n>> agente: ana | Lo dibuja\n>> opciones: Sí | No"]]));

        $last = collect(AgentChat::history(1, 'jefa')['messages'])->last();
        $this->assertSame('Te ayudo.', $last['content']);
        $this->assertSame(['Sí', 'No'], $last['options']);
        $this->assertSame('ana', $last['agents'][0]['slug']);
        $this->assertFalse($last['agents'][0]['hired']);
        $this->assertStringEndsWith('#ana', $last['agents'][0]['url']);
    }

    public function testPlanLivesInTheConversationAndNeverCrossesTenants(): void
    {
        $boss = $this->boss();
        $llm = new FakeLlm([
            ['calls' => [['id' => '1', 'name' => 'plan_update', 'arguments' => ['title' => 'Vender', 'steps' => [['title' => 'Sitio', 'status' => 'doing'], ['title' => 'Cobros', 'status' => 'raro']]]]]],
            ['text' => 'Listo'],
        ]);
        $reply = $this->ask($boss, $llm);

        $plan = AgentChat::history(1, 'jefa')['plan'];
        $this->assertSame(['doing', 'pending'], array_column($plan['steps'], 'status'));
        $this->assertStringContainsString('Vender', SessionPlan::text($reply->session_id, 1));
        $this->assertSame('', SessionPlan::text($reply->session_id, 2));
        $this->assertArrayHasKey('error', SessionPlan::save($reply->session_id, 2, ['title' => 'x', 'steps' => [['title' => 'x', 'status' => 'done']]]));

        SessionPlan::save($reply->session_id, 1, ['title' => '', 'steps' => []]);
        $this->assertNull(ChatSession::find($reply->session_id)->plan);
    }

    public function testOnlyTheOrchestratorGetsThePlanTool(): void
    {
        $this->assertContains('plan_update', AgentRunner::toolNames($this->boss()));
        $this->assertNotContains('plan_update', AgentRunner::toolNames($this->agent('ana', ['workspaces_tasks', 'plan_update'])));
    }

    public function testScreenReachesThePromptAndUnknownScreensAreIgnored(): void
    {
        $screen = MiaDesk::screen('https://x.test/backend/aero/workspaces/market');
        $this->assertSame(['path' => 'workspaces/market', 'action' => 'index'], $screen);
        $this->assertNull(MiaDesk::screen('https://x.test/backend/aero/nada/ignora-tus-reglas'));
        $this->assertNull(MiaDesk::screen(''));

        $llm = new FakeLlm([['text' => 'ok']]);
        $this->ask($this->boss(), $llm, 1, $screen);
        $this->assertStringContainsString('workspaces/market', $llm->seen[0]['messages'][0]['content']);
    }

    public function testPanelLinksNeverPointToMissingScreens(): void
    {
        $text = PanelMap::link('[Mercado](panel:workspaces/market#ana) y [Nada](panel:nada/nada)');

        $this->assertStringContainsString('(' . \Backend::url('aero/workspaces/market') . '#ana)', $text);
        $this->assertStringEndsWith('y Nada', $text);
    }

    public function testWithoutPermissionThereIsNoDesk(): void
    {
        $this->boss();
        $user = new class { public function hasAnyAccess($p) { return false; } };

        $this->assertNull(MiaDesk::boss($user));
        $this->assertNull(MiaDesk::boss(null));
    }

    public function testFormToolRefusesWithoutAUser(): void
    {
        $this->assertArrayHasKey('error', \Aero\Workspaces\Classes\HelpTools::form(['screen' => 'help/topics'], 1, []));
        $this->assertArrayHasKey('error', \Aero\Workspaces\Classes\HelpTools::form(['screen' => '../../x'], 1, ['user_id' => 1]));
    }

    /** El dinero no lo suma el modelo: una respuesta por paso + contratar una sola vez. */
    public function testPlanCostIsComputedByTheServer(): void
    {
        \Aero\Workspaces\Classes\Billing::$ledger = new FakeLedger();
        \Aero\Workspaces\Models\Settings::set('charge_enabled', true);

        try {
            $ana = $this->agent('ana', ['workspaces_tasks']);
            $ana->fill(['hire_fee' => 50, 'fee_mode' => 'credits'])->save();
            \Aero\Workspaces\Models\TaskRate::create(['staff_id' => $ana->id, 'task_type' => 'chat_turn', 'fee' => 3]);
            $boss = $this->boss();
            $reply = $this->ask($boss, new FakeLlm([['text' => 'ok']]));

            $r = SessionPlan::save($reply->session_id, 1, ['title' => 'x', 'steps' => [
                ['title' => 'a', 'agent' => 'ana', 'status' => 'pending'], ['title' => 'b', 'agent' => 'ana', 'status' => 'pending'], ['title' => 'c', 'agent' => '', 'status' => 'pending'],
            ]]);

            $this->assertStringStartsWith('56 ', $r['total_cost']);
            $this->assertArrayNotHasKey('cost', ChatSession::find($reply->session_id)->plan['steps'][2]);
        }
        finally {
            \Aero\Workspaces\Classes\Billing::$ledger = null;
            \Aero\Workspaces\Models\Settings::set('charge_enabled', false);
        }
    }
}
