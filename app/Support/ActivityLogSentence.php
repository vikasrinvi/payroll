<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Support\HtmlString;

/**
 * Activity Log in plain words: "System Admin changed the attendance of Neha Verma (EMP002) for Oct 2026 — 2 day(s)",
 * so anyone can read what happened without knowing the screens' names.
 */
class ActivityLogSentence
{
    public static function for(ActivityLog $log): HtmlString
    {
        $who = '<strong>' . e($log->user_name ?: __('activity.the_system')) . '</strong>';
        $verb = __('activity.sentence.' . $log->action);
        if ($verb === 'activity.sentence.' . $log->action) {
            $verb = mb_strtolower(__('activity.actions.' . $log->action));
        }
        // created / changed / removed say what kind of record; the other actions already say it.
        $thing = '';
        if (in_array($log->action, ['created', 'updated', 'deleted'], true) && ($log->subject_type || $log->module === 'attendance')) {
            $things = __('activity.sentence_things');
            $thing = $things[$log->module === 'attendance' ? 'attendance' : (string) $log->subject_type]
                ?? mb_strtolower(__('activity.subjects.' . $log->subject_type));
            if ($thing === mb_strtolower('activity.subjects.' . $log->subject_type)) {
                $thing = '';
            }
        }
        // Logging in / out is about the person themself: no need to name them twice. A setting by its page name.
        $label = (string) $log->subject_label;
        if ($log->subject_type === 'Setting') {
            $label = __('activity.setting_names')[$label] ?? ucfirst(str_replace('_', ' ', $label));
        }
        $what = in_array($log->action, ['login', 'logout'], true) ? '' : self::label($label);
        // A whole month at once (Generate / Transfer All): "made the salaries for Sep 2026", not "the salary of Salary – Sep 2026".
        if (preg_match('/^.+ – ([A-Z][a-z]{2} \d{4})$/u', $label, $month) && ! $log->subject_id && strpos($verb, 'the salary of') !== false) {
            $verb = str_replace('the salary of', 'the salaries for', $verb);
            $what = '<strong>' . e($month[1]) . '</strong>';
        }
        $count = count($log->changes ?: []);
        $extra = '';
        if ($log->action === 'updated' && $count > 0) {
            $extra = ' — ' . e(trans_choice($log->module === 'attendance' ? 'activity.sentence_count_days' : 'activity.sentence_count_fields', $count, ['count' => $count]));
        }

        return new HtmlString(trim($who . ' ' . e($verb) . ($thing !== '' ? ' ' . e($thing) : '') . ($what !== '' ? ' ' . $what : '')) . $extra . '.');
    }

    /** "EMP002 - Neha Verma – Oct 2026" → "Neha Verma (EMP002) for Oct 2026"; "EMP002 - Neha" → "Neha (EMP002)". */
    private static function label(string $label): string
    {
        $label = trim($label);
        if ($label === '' || $label === '-') {
            return '';
        }
        if (preg_match('/^(\S+) - (.+?) – ([A-Z][a-z]{2} \d{4})$/u', $label, $m)) {
            return '<strong>' . e($m[2]) . '</strong> (' . e($m[1]) . ') for ' . e($m[3]);
        }
        // "FS - Field Staff" → "Field Staff (FS)"; "SF - SF" → "SF" (a code in front of the name).
        if (preg_match('/^(\S{1,12}) - (.+)$/u', $label, $m)) {
            return $m[1] === $m[2] ? '<strong>' . e($m[2]) . '</strong>' : '<strong>' . e($m[2]) . '</strong> (' . e($m[1]) . ')';
        }

        return '<strong>' . e($label) . '</strong>';
    }
}
