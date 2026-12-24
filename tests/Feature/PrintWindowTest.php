<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * A print window (sheet or payslip) has Print and Close of its own, stays open after the browser's
 * print box closes, and the buttons do not come on the paper.
 */
class PrintWindowTest extends TestCase
{
    public function test_print_windows_have_their_own_print_and_close(): void
    {
        $script = file_get_contents(public_path('js/payroll-ajax.js'));

        $this->assertSame(2, substr_count($script, 'addPrintBar(printWindow.document);'));
        $this->assertSame(2, substr_count($script, 'printWindow.print();'));
        $this->assertStringContainsString('@media print{.print-window-bar{display:none!important}}', $script);
        $this->assertStringNotContainsString('printWindow.close()', $script);
        $this->assertNotSame('js.print_window_print', __('js.print_window_print'));
        $this->assertNotSame('js.print_window_close', __('js.print_window_close'));
    }

    public function test_printed_sheets_have_the_same_margin_on_all_four_sides(): void
    {
        $script = file_get_contents(public_path('js/payroll-ajax.js'));
        $this->assertStringContainsString('const PRINT_MARGIN_MM = 10;', $script);
        $this->assertStringContainsString('margin:${PRINT_MARGIN_MM}mm${stacked', $script);
        $this->assertStringContainsString('@media print{body{margin:0}}table{margin-left:auto;margin-right:auto}', $script);

        $this->assertStringContainsString('margin: 10mm; }', file_get_contents(resource_path('views/payroll/paysheet-pdf.blade.php')));
        $this->assertStringContainsString('margin: 10mm; @top-right', file_get_contents(resource_path('views/payroll/reports-pdf.blade.php')));

        // Full pages share the room left among their rows; the last page stays as it is.
        $this->assertStringContainsString('index < pages.length - 1 ? spare[index] / pageRows.length : 0', file_get_contents(public_path('js/paged-table.js')));
    }
}
