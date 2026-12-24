<?php

namespace App\Services;

use App\Repositories\SettingRepository;
use Illuminate\Support\Collection;

/** Payslips into one PDF: 1 to 5 on a sheet, on the paper and orientation chosen (Payroll → Payslips). */
class PayslipPrinter
{
    private PdfRenderer $pdf;
    private SettingRepository $settings;

    public function __construct(PdfRenderer $pdf, SettingRepository $settings)
    {
        $this->pdf = $pdf;
        $this->settings = $settings;
    }

    /** The print choices, cleaned: unknown values fall back to the defaults in config('payroll.payslip_print'). */
    public static function options(array $input): array
    {
        $config = config('payroll.payslip_print');
        $perPage = (int) ($input['slips_per_page'] ?? $config['per_page']);
        $paper = (string) ($input['paper'] ?? $config['paper']);
        $orientation = (string) ($input['orientation'] ?? $config['orientation']);

        return [
            'per_page' => in_array($perPage, $config['per_page_options'], true) ? $perPage : $config['per_page'],
            'paper' => isset($config['papers'][$paper]) ? $paper : $config['paper'],
            'orientation' => in_array($orientation, ['portrait', 'landscape'], true) ? $orientation : $config['orientation'],
            // Off by default: Other / Other Expense stay one line each.
            'details' => filter_var($input['details'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /** @param Collection $slips PayrollEmployee rows; returns the PDF path. */
    public function render(Collection $slips, array $options, string $key): string
    {
        $slips = new \Illuminate\Database\Eloquent\Collection($slips->values()->all());
        // One payslip alone gets the whole sheet at full size (not a third of an empty sheet).
        if ($slips->count() === 1) {
            $options['per_page'] = 1;
        }
        $slips->loadMissing(['employee.department', 'employee.company', 'run.period', 'items']);
        $html = view('payroll.payslips-print', [
            'slips' => $slips,
            'perPage' => $options['per_page'],
            'paper' => config('payroll.payslip_print.papers.' . $options['paper']),
            'orientation' => $options['orientation'],
            'showDetails' => $options['details'] ?? false,
            'payslipLogoUrl' => $this->pdf->logoDataUrl($this->settings->all()['logo_path'] ?? config('payroll.defaults.logo_path')),
        ])->render();

        // About a second per 20 slips in Chrome; never less than 30 seconds.
        return $this->pdf->render($html, $key, max(30, (int) ceil($slips->count() / 10) + 30));
    }
}
