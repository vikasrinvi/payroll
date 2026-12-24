{{-- A tab opened for background work (e.g. Print): waits for the file, then shows it. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $task->label }}</title>
    <style>
        body { align-items: center; background: #f6f6f9; color: #2f2b3d; display: flex; font-family: Arial, Helvetica, sans-serif; justify-content: center; margin: 0; min-height: 100vh; }
        .box { background: #fff; border-radius: 10px; box-shadow: 0 4px 18px rgba(0, 0, 0, .08); max-width: 420px; padding: 28px 32px; text-align: center; }
        .bar { background: #eee; border-radius: 6px; height: 8px; margin: 18px 0 10px; overflow: hidden; }
        .bar div { background: #d93d2f; height: 100%; transition: width .4s; width: 2%; }
        .muted { color: #6f6b7d; font-size: 14px; }
        .failed { color: #c0392b; }
    </style>
</head>
<body>
    <div class="box">
        <h3 style="margin:0 0 6px">{{ $task->label }}</h3>
        <div class="muted" id="message">{{ __('messages.tasks.wait_text') }}</div>
        <div class="bar"><div id="bar"></div></div>
        <div class="muted" id="status">{{ $taskStatusLabels[$task->status] ?? '' }}</div>
    </div>
    <script>
        (function () {
            var statusUrl = @json(route('tasks.show', $task));
            function check() {
                fetch(statusUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (response) { return response.json(); })
                    .then(function (json) {
                        var task = json.task;
                        document.getElementById('bar').style.width = Math.max(2, task.progress) + '%';
                        document.getElementById('status').textContent = task.status_label;
                        if (task.failed) {
                            var message = document.getElementById('message');
                            message.textContent = task.message;
                            message.className = 'failed';
                            return;
                        }
                        if (task.file_url) {
                            // Shown too, in case the browser does not open it by itself.
                            var message = document.getElementById('message');
                            message.innerHTML = '';
                            var link = document.createElement('a');
                            link.href = task.file_url;
                            link.textContent = @json(__('messages.tasks.open_file'));
                            link.style.fontWeight = '700';
                            message.appendChild(document.createTextNode(task.message + ' '));
                            message.appendChild(link);
                            window.location.replace(task.file_url);
                            return;
                        }
                        setTimeout(check, 1500);
                    })
                    .catch(function () { setTimeout(check, 3000); });
            }
            check();
        })();
    </script>
</body>
</html>
