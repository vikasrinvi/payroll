<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

trait RendersAjax
{
    /**
     * @param  string  $view
     */
    protected function renderPage(Request $request, $view, array $data = [])
    {
        if ($request->ajax()) {
            return view($view, $data);
        }

        return view('layouts.app', array_merge($data, [
            'contentView' => $view,
        ]));
    }
}
