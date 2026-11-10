<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Contact Form Submission</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 40px 20px; }
        .header { background: #1e293b; color: white; padding: 20px; border-radius: 8px 8px 0 0; }
        .content { background: #f8fafc; padding: 30px; border-radius: 0 0 8px 8px; }
        .field { margin-bottom: 15px; }
        .label { font-weight: 600; color: #475569; }
        .value { margin-top: 4px; }
        .footer { margin-top: 30px; padding-top: 20px; border-top: 1px solid #e2e8f0; font-size: 14px; color: #64748b; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 style="margin: 0; font-size: 24px;">New Contact Form Submission</h1>
            <p style="margin: 10px 0 0; opacity: 0.9;">You have received a new message from the {{ $companyName }} contact form.</p>
        </div>
        <div class="content">
            <div class="field">
                <span class="label">Name:</span>
                <div class="value">{{ $name }}</div>
            </div>
            <div class="field">
                <span class="label">Email:</span>
                <div class="value">{{ $email }}</div>
            </div>
            @if ($phone)
            <div class="field">
                <span class="label">Phone:</span>
                <div class="value">{{ $phone }}</div>
            </div>
            @endif
            <div class="field">
                <span class="label">Message:</span>
                <div class="value" style="white-space: pre-wrap;">{{ $messageText }}</div>
            </div>
        </div>
        <div class="footer">
            This message was sent from the {{ $companyName }} website contact form.
        </div>
    </div>
</body>
</html>
