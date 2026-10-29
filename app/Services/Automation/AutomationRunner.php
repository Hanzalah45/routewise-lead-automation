<?php

namespace App\Services\Automation;

use App\Models\Automation;
use App\Models\AutomationRun;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Runs the enabled automations for an event, inside the current workspace. Safety rules:
 *  - a failure in an automation never stops the thing that triggered it (a lead is still saved);
 *  - a run is recorded once per automation and event, so a repeated event does nothing twice;
 *  - actions never trigger further automations, so two automations cannot loop;
 *  - every matching run is recorded with what happened.
 */
class AutomationRunner
{
    private static bool $running = false;

    public function __construct(private readonly ConditionEvaluator $conditions, private readonly ActionExecutor $actions) {}

    public function dispatch(string $trigger, Model $subject, string $eventKey): void
    {
        if (self::$running) {
            return;
        }

        try {
            $facts = $this->conditions->facts($subject);
            foreach (Automation::where('enabled', true)->where('trigger', $trigger)->get() as $automation) {
                if ($this->conditions->matches($automation->conditions ?? [], $facts) && ! AutomationRun::where('automation_id', $automation->id)->where('event_key', $eventKey)->exists()) {
                    $this->execute($automation, $subject, $eventKey);
                }
            }
        } catch (Throwable $e) {
            report($e);   // never let an automation break lead intake or a deal move
        }
    }

    private function execute(Automation $automation, Model $subject, string $eventKey): void
    {
        $run = AutomationRun::create(['automation_id' => $automation->id, 'event_key' => $eventKey, 'subject' => class_basename($subject).' '.$subject->getKey(), 'status' => 'ok']);

        self::$running = true;
        $messages = [];
        $status = 'ok';
        try {
            foreach ($automation->actions ?? [] as $action) {
                $result = $this->actions->run($action, $subject);
                $messages[] = (Automation::ACTIONS[$action['type']] ?? $action['type']).': '.$result['message'];
                if ($result['status'] === 'failed') {
                    $status = 'failed';
                } elseif ($result['status'] === 'skipped' && $status === 'ok') {
                    $status = 'skipped';
                }
            }
        } catch (Throwable $e) {
            report($e);
            $status = 'failed';
            $messages[] = 'Error: '.$e->getMessage();
        } finally {
            self::$running = false;
        }

        $run->update(['status' => $status, 'message' => mb_substr(implode(' ', $messages), 0, 1000)]);
    }
}
