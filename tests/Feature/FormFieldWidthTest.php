<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Form windows are wide enough for their values, and the Formula box suggests field names. */
class FormFieldWidthTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    public function test_form_with_narrow_fields_opens_wide(): void
    {
        $html = view('shared.form-modal', ['modalId' => 'narrowModal', 'title' => 'T', 'storeAction' => '/x', 'fields' => [
            ['name' => 'a', 'label' => 'A', 'class' => 'col-md-3'],
        ]])->render();
        $this->assertStringContainsString('modal-dialog modal-xl', $html);

        $html = view('shared.form-modal', ['modalId' => 'wideModal', 'title' => 'T', 'storeAction' => '/x', 'fields' => [
            ['name' => 'a', 'label' => 'A', 'class' => 'col-md-6'],
        ]])->render();
        $this->assertStringContainsString('modal-dialog modal-lg', $html);
    }

    public function test_formula_box_suggests_field_names(): void
    {
        $html = $this->get(route('payroll-components.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-autocomplete="formula"', $html);
        preg_match('/<script type="application\/json" data-formula-words>(.*?)<\/script>/s', $html, $match);
        $words = collect(json_decode($match[1] ?? '[]', true))->pluck('word');
        foreach (['basic', 'gross', 'head_hra', 'employee_pf_amount', 'min('] as $word) {
            $this->assertTrue($words->contains($word), "$word is suggested");
        }
    }
}
