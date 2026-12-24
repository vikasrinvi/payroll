<?php

namespace App\Repositories;

use App\Models\LeavePayRule;
use App\Models\ProfessionalTaxSlab;
use App\Models\StatutoryPayrollRule;
use App\Models\WageBasis;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Statutory Rules page: PF / ESIC rules and the masters listed with them
 * (wage bases, leave pay rules, Professional Tax slabs).
 */
class StatutoryPayrollRuleRepository
{
    /** The masters the Statutory Rules page lists next to the rules table. */
    public function pageData(): array
    {
        return [
            'wageBases' => WageBasis::withCount(['rules', 'leavePayRules'])->orderBy('name')->get(),
            'leavePayRules' => LeavePayRule::with('wageBasis')->orderByDesc('effective_from')->get(),
            'ptSlabs' => ProfessionalTaxSlab::where('status', PayrollConstants::STATUS_ACTIVE)
                ->orderBy('state')->orderBy('gender')->orderByDesc('effective_from')->orderBy('min_gross')->get()->groupBy('state'),
            'wageBasisOptions' => WageBasis::forSelect(),
            'wagePartOptions' => WageBasis::partOptions(),
        ];
    }

    /** The newest active ESIC rule (what the employee form describes). */
    public function latestActiveEsicRule(): ?StatutoryPayrollRule
    {
        return StatutoryPayrollRule::where('rule_type', StatutoryPayrollRule::ESIC)
            ->where('status', PayrollConstants::STATUS_ACTIVE)
            ->orderByDesc('effective_from')
            ->first();
    }

    public function create(array $data): StatutoryPayrollRule
    {
        $this->ensureNoActiveOverlap($data);

        return StatutoryPayrollRule::create($data);
    }

    public function update(StatutoryPayrollRule $rule, array $data): StatutoryPayrollRule
    {
        $this->ensureNoActiveOverlap($data, $rule);
        $rule->update($data);

        return $rule;
    }

    public function activate(StatutoryPayrollRule $rule): StatutoryPayrollRule
    {
        $data = $rule->only([
            'rule_type',
            'wage_basis_id',
            'wage_ceiling',
            'effective_from',
            'effective_to',
            'status',
        ]);
        $data['status'] = PayrollConstants::STATUS_ACTIVE;

        $this->ensureNoActiveOverlap($data, $rule);
        $rule->update(['status' => PayrollConstants::STATUS_ACTIVE]);

        return $rule;
    }

    public function deactivate(StatutoryPayrollRule $rule): StatutoryPayrollRule
    {
        $rule->update(['status' => PayrollConstants::STATUS_INACTIVE]);

        return $rule;
    }

    private function ensureNoActiveOverlap(array $data, ?StatutoryPayrollRule $ignoreRule = null): void
    {
        if ((int) ($data['status'] ?? PayrollConstants::STATUS_INACTIVE) !== PayrollConstants::STATUS_ACTIVE) {
            return;
        }

        // Same kind = same type, same wage basis, and both with or both without a wage ceiling
        // (e.g. "PF 12% up to 15,000" and "PF on full Basic + DA" are different PF types and both stay active).
        // A ceiling of 0 means no ceiling (PF on the full wage), like an empty one.
        $hasCeiling = (float) ($data['wage_ceiling'] ?? 0) > 0;
        $overlap = StatutoryPayrollRule::where('rule_type', $data['rule_type'])
            ->where('status', PayrollConstants::STATUS_ACTIVE)
            ->when(array_key_exists('wage_basis_id', $data), function ($query) use ($data) {
                $query->where('wage_basis_id', $data['wage_basis_id']);
            })
            ->when($hasCeiling, function ($query) {
                $query->where('wage_ceiling', '>', 0);
            }, function ($query) {
                $query->where(function ($none) {
                    $none->whereNull('wage_ceiling')->orWhere('wage_ceiling', '<=', 0);
                });
            })
            ->when($ignoreRule, function ($query) use ($ignoreRule) {
                $query->where('id', '!=', $ignoreRule->id);
            })
            ->whereDate('effective_from', '<=', $data['effective_to'] ?: '9999-12-31')
            ->where(function ($query) use ($data) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $data['effective_from']);
            })
            ->first();

        if ($overlap) {
            throw ValidationException::withMessages([
                'effective_from' => __('messages.statutory.overlap', ['name' => $overlap->name]),
            ]);
        }
    }

    public function createWageBasis(array $data): WageBasis
    {
        return WageBasis::create($data);
    }

    public function updateWageBasis(WageBasis $wageBasis, array $data): WageBasis
    {
        $wageBasis->update($data);

        return $wageBasis;
    }

    /** Only a wage basis no rule uses can be removed. */
    public function deleteWageBasis(WageBasis $wageBasis): void
    {
        $used = $wageBasis->rules()->count() + $wageBasis->leavePayRules()->count();
        if ($used > 0) {
            throw ValidationException::withMessages(['wage_basis' => __('messages.wage_basis.in_use', ['count' => $used])]);
        }
        $wageBasis->delete();
    }

    public function createLeavePayRule(array $data): LeavePayRule
    {
        $this->prepareLeavePayRule($data);

        return LeavePayRule::create($data);
    }

    public function updateLeavePayRule(LeavePayRule $rule, array $data): LeavePayRule
    {
        $this->prepareLeavePayRule($data, $rule);
        $rule->update($data);

        return $rule;
    }

    public function deleteLeavePayRule(LeavePayRule $rule): void
    {
        $rule->delete();
    }

    /**
     * A new rule from a later date ends the open rule before it (its months keep the old rule);
     * otherwise only one rule may cover a date.
     */
    private function prepareLeavePayRule(array $data, ?LeavePayRule $rule = null): void
    {
        $previous = $data['effective_to'] ? null : LeavePayRule::where('status', PayrollConstants::STATUS_ACTIVE)->whereNull('effective_to')
            ->whereDate('effective_from', '<', $data['effective_from'])
            ->when($rule, function ($query) use ($rule) {
                $query->whereKeyNot($rule->id);
            })
            ->orderByDesc('effective_from')
            ->first();

        $overlap = LeavePayRule::where('status', PayrollConstants::STATUS_ACTIVE)
            ->when($rule, function ($query) use ($rule) {
                $query->whereKeyNot($rule->id);
            })
            ->when($previous, function ($query) use ($previous) {
                $query->whereKeyNot($previous->id);
            })
            ->where(function ($query) use ($data) {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $data['effective_from']);
            })
            ->when($data['effective_to'], function ($query) use ($data) {
                $query->whereDate('effective_from', '<=', $data['effective_to']);
            })
            ->first();
        if ($overlap) {
            throw ValidationException::withMessages(['effective_from' => __('messages.leave_pay_rule.overlap', [
                'name' => $overlap->name,
                'period' => $overlap->periodLabel(),
            ])]);
        }
        if ($previous) {
            $previous->update(['effective_to' => Carbon::parse($data['effective_from'])->subDay()->toDateString()]);
        }
    }

    public function createProfessionalTaxSlab(array $data): ProfessionalTaxSlab
    {
        $this->ensureNoSlabOverlap($data);

        return ProfessionalTaxSlab::create($data);
    }

    public function updateProfessionalTaxSlab(ProfessionalTaxSlab $slab, array $data): ProfessionalTaxSlab
    {
        $this->ensureNoSlabOverlap($data, $slab);
        $slab->update($data);

        return $slab;
    }

    public function deleteProfessionalTaxSlab(ProfessionalTaxSlab $slab): void
    {
        $slab->delete();
    }

    /** Within a state (and gender), only one slab may cover a salary on a date. */
    private function ensureNoSlabOverlap(array $data, ?ProfessionalTaxSlab $slab = null): void
    {
        $overlap = ProfessionalTaxSlab::where('state', $data['state'])
            ->where('status', PayrollConstants::STATUS_ACTIVE)
            ->when($data['gender'] === null, function ($query) {
                $query->whereNull('gender');
            }, function ($query) use ($data) {
                $query->where('gender', $data['gender']);
            })
            ->when($slab, function ($query) use ($slab) {
                $query->whereKeyNot($slab->id);
            })
            ->where(function ($query) use ($data) {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $data['effective_from']);
            })
            ->when($data['effective_to'], function ($query) use ($data) {
                $query->whereDate('effective_from', '<=', $data['effective_to']);
            })
            ->where(function ($query) use ($data) {
                $query->whereNull('max_gross')->orWhere('max_gross', '>=', $data['min_gross']);
            })
            ->when($data['max_gross'] !== null, function ($query) use ($data) {
                $query->where('min_gross', '<=', $data['max_gross']);
            })
            ->first();
        if ($overlap) {
            throw ValidationException::withMessages(['min_gross' => __('messages.professional_tax.overlap', [
                'state' => $overlap->stateName(),
                'range' => $overlap->rangeLabel(),
                'period' => $overlap->periodLabel(),
            ])]);
        }
    }
}
