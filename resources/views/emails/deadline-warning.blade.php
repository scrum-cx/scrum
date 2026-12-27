<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Scrum Deadline Warnings</title>
</head>
<body style="font-family: Arial, sans-serif; color: #0f172a; background: #f1f5f9; padding: 24px;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px;">
        <h1 style="margin: 0 0 8px; font-size: 20px; color: #0f172a;">Scrum Deadline Warnings</h1>
        <p style="margin: 0 0 20px; font-size: 14px; color: #475569;">
            Hi {{ $user->name }}, you have <strong>{{ $alerts->count() }}</strong> deadline alert(s) requiring your attention:
        </p>

        @foreach ($alerts as $alert)
            <div style="border: 1px solid {{ $alert->severity === 'danger' ? '#fecdd3' : '#fde68a' }}; background: {{ $alert->severity === 'danger' ? '#fff1f2' : '#fffbeb' }}; border-radius: 8px; padding: 12px 14px; margin-bottom: 12px;">
                <p style="margin: 0 0 4px; font-size: 12px; font-weight: bold; text-transform: uppercase; color: {{ $alert->severity === 'danger' ? '#be123c' : '#92400e' }};">
                    {{ $alert->typeLabel() }}
                </p>
                <p style="margin: 0 0 4px; font-size: 14px; font-weight: bold; color: #0f172a;">
                    {{ $alert->title }}
                </p>
                <p style="margin: 0; font-size: 13px; color: #334155;">
                    {{ $alert->message }}
                </p>
            </div>
        @endforeach

        <p style="margin: 20px 0 0;">
            <a href="{{ route('notifications.index') }}" style="display: inline-block; background: #0d9488; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-size: 13px; font-weight: bold;">
                Open Notifications in Scrum
            </a>
        </p>
    </div>
</body>
</html>
