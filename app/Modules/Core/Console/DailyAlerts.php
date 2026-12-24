<?php

namespace App\Modules\Core\Console;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Enrolment;
use App\Modules\Core\Support\Alerts;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Feedback\Models\FeedbackCase;
use Illuminate\Console\Command;

/** Morning digest: overdue complaints, enrolments waiting for a decision, codes about to expire. */
class DailyAlerts extends Command
{
    protected $signature = 'aid:daily-alerts';

    protected $description = 'Send the daily in-app alerts to staff';

    public function handle(): int
    {
        $sent = 0;

        // Overdue feedback: to the assignee, or to the case handlers of the office when unassigned.
        foreach (FeedbackCase::overdue()->get() as $case) {
            $users = $case->assigned_to
                ? User::whereKey($case->assigned_to)->get()
                : Alerts::usersWith($case->sensitivity === 'restricted' ? 'feedback.restricted.manage' : 'feedback.manage', $case->office_id);
            Alerts::send($users, 'feedback_overdue', ['reference' => $case->reference], "/feedback/{$case->ulid}");
            $sent += $users->count();
        }

        // Enrolments verified more than 3 days ago and still waiting for a decision.
        foreach (Alerts::usersWith('beneficiaries.enrolments.decide') as $user) {
            $count = Enrolment::where('status', 'verified')->where('verified_at', '<', now()->subDays(3))
                ->whereHas('project', fn ($p) => $p->whereIn('office_id', $user->projectOfficeIds()))
                ->whereHas('household', fn ($h) => $h->whereIn('office_id', $user->visibleOfficeIds()))->count();
            if ($count) {
                Alerts::send([$user], 'enrolments_waiting', ['count' => $count], '/enrolments?status=verified');
                $sent++;
            }
        }

        // Cash codes expiring within two days while households have not redeemed yet.
        $expiring = Distribution::where('status', 'in_progress')->whereNotNull('codes_expire_at')
            ->whereBetween('codes_expire_at', [now()->startOfDay(), now()->addDays(2)->endOfDay()])
            ->withCount(['recipients as waiting' => fn ($q) => $q->where('status', 'listed')])->with('project')->get();
        foreach ($expiring->where('waiting', '>', 0) as $distribution) {
            $users = Alerts::usersWith('distributions.manage')->filter(fn ($u) => $u->canSeeProjectOffice($distribution->project->office_id));
            Alerts::send($users, 'codes_expiring', ['code' => $distribution->code, 'count' => $distribution->waiting], "/distributions/{$distribution->ulid}");
            $sent += $users->count();
        }

        // Warehouse items below their minimum stock.
        $items = \App\Modules\Inventory\Models\InventoryItem::all()->keyBy('id');
        foreach (\App\Modules\Inventory\Models\Warehouse::where('is_active', true)->get() as $warehouse) {
            foreach ($warehouse->balances() as $itemId => $balance) {
                $item = $items[$itemId] ?? null;
                if ($item && $balance < $item->low_stock_threshold) {
                    $users = Alerts::usersWith('inventory.manage', $warehouse->office_id);
                    Alerts::send($users, 'stock_low', ['item' => $item->code, 'warehouse' => $warehouse->code, 'balance' => $balance], "/inventory/{$warehouse->ulid}");
                    $sent += $users->count();
                }
            }
        }

        // Donor reports due in 7 days, due today, or late (BR-PRG-9): to grants officers who see the grant.
        $reports = \App\Modules\Programmes\Models\GrantReport::whereNull('submitted_at')
            ->where(fn ($q) => $q->whereDate('due_date', '<=', today())->orWhereDate('due_date', today()->addDays(7)))
            ->whereHas('grant', fn ($g) => $g->where('status', '!=', 'closed'))->with('grant')->get();
        foreach ($reports as $report) {
            $grant = $report->grant;
            $users = Alerts::usersWith('projects.grants.manage')
                ->filter(fn ($u) => \App\Modules\Programmes\Models\Grant::visibleTo($u)->whereKey($grant->id)->exists());
            $type = $report->due_date->lt(today()) ? 'grant_report_overdue' : 'grant_report_due';
            Alerts::send($users, $type, ['report' => $report->title, 'grant' => $grant->donor_reference, 'date' => $report->due_date->toDateString()], "/grants/{$grant->ulid}");
            $sent += $users->count();
        }

        $this->info("{$sent} alerts sent.");

        return self::SUCCESS;
    }
}
