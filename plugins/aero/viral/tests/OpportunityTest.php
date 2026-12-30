<?php namespace Aero\Viral\Tests;

use Aero\Viral\Classes\OpportunityService;
use Aero\Viral\Models\Opportunity;
use Illuminate\Support\Facades\RateLimiter;
use October\Rain\Exception\ApplicationException;
use October\Rain\Exception\ValidationException;
use PluginTestCase;

class OpportunityTest extends PluginTestCase
{
    protected function input(array $over = []): array
    {
        return array_merge([
            'track' => 'shorts', 'title' => 'UGC para tienda de ropa', 'description' => 'Video de 20 s', 'department' => 'Santa Cruz', 'city' => 'Santa Cruz de la Sierra',
            'rate_model' => 'per_second', 'rate_amount' => '7', 'slots' => '3', 'contact_name' => 'Ana', 'company' => 'Tienda', 'phone' => '71234567', 'email' => 'ana@example.com',
        ], $over);
    }

    public function testSubmitCreatesPendingWithFee(): void
    {
        RateLimiter::clear('viral-opp:1.1.1.1');
        $o = (new OpportunityService)->submit($this->input(), '1.1.1.1');
        $this->assertSame('pending', $o->status);
        $this->assertSame('+59171234567', $o->phone);
        $this->assertEquals(20.0, (float) $o->fee_percent);
        $this->assertSame(8.4, $o->brand_amount); // 7 + 20 %
    }

    public function testShortsMinimumAndModels(): void
    {
        foreach ([['rate_amount' => '4'], ['rate_model' => 'per_hour'], ['track' => 'live', 'rate_model' => 'per_second'], ['track' => 'live', 'rate_model' => 'commission_percent', 'rate_amount' => '101']] as $bad) {
            try {
                RateLimiter::clear('viral-opp:2.2.2.2');
                (new OpportunityService)->submit($this->input($bad), '2.2.2.2');
                $this->fail('Debía fallar: ' . json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->getFields());
            }
        }
        $this->assertSame(0, Opportunity::count());
    }

    public function testHoneypotAndRateLimit(): void
    {
        RateLimiter::clear('viral-opp:3.3.3.3');
        try {
            (new OpportunityService)->submit($this->input(['website' => 'x']), '3.3.3.3');
            $this->fail('honeypot');
        } catch (ApplicationException $e) {
            $this->assertSame(0, Opportunity::count());
        }
        RateLimiter::clear('viral-opp:4.4.4.4');
        $this->expectException(ApplicationException::class);
        for ($i = 0; $i < 6; $i++) {
            (new OpportunityService)->submit($this->input(), '4.4.4.4');
        }
    }

    public function testModerationFiresEvents(): void
    {
        RateLimiter::clear('viral-opp:5.5.5.5');
        $o = (new OpportunityService)->submit($this->input(['track' => 'live', 'rate_model' => 'per_hour', 'rate_amount' => '100']), '5.5.5.5');
        $fired = [];
        foreach (['Approved', 'Rejected', 'Closed'] as $e) {
            \Event::listen('aero.viral.opportunity' . $e, function () use (&$fired, $e) { $fired[] = $e; });
        }
        $o->approve(1);
        $this->assertSame('approved', $o->fresh()->status);
        $o->reject(1, 'No cumple');
        $this->assertSame('No cumple', $o->fresh()->review_notes);
        $o->close(1);
        $this->assertSame('closed', $o->fresh()->status);
        $this->assertSame(['Approved', 'Rejected', 'Closed'], $fired);
    }

    public function testAceptaLargosYEdicion(): void
    {
        foreach ([['long', 'per_minute'], ['edit', 'per_project']] as $i => [$track, $model]) {
            $o = (new OpportunityService)->submit($this->input(['track' => $track, 'rate_model' => $model, 'rate_amount' => '80']), "6.6.6.{$i}");
            $this->assertSame($track, $o->track);
            $this->assertStringContainsString($model === 'per_minute' ? 'por minuto' : 'por proyecto', $o->rate_label);
        }
    }
}
