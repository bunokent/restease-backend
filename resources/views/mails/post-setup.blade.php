<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Account Setup Complete</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f9fafb; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased; color: #1f2937;">

@php
    $roles = $roles ?? [];
    $isClient = in_array('client', $roles, true);
    $accountLabel = $isClient ? 'client' : 'employee';
@endphp

<!-- Preheader (hidden preview text) -->
<div style="display: none; max-height: 0; overflow: hidden; mso-hide: all;">
    Your Restease {{ $accountLabel }} account has been successfully set up. You can now log in and start using the platform.
</div>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f9fafb;">
    <tr>
        <td style="padding: 40px 20px;">

            <!-- Main Container -->
            <table role="presentation" align="center" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width: 600px; margin: 0 auto;">

                <!-- Logo -->
                <tr>
                    <td align="center" style="padding-bottom: 32px;">
                        <img src="{{ asset('st-william-logo.png') }}"
                             alt="St. William"
                             width="160"
                             height="auto"
                             style="display: block; border: none; outline: none; max-width: 160px; height: auto;">
                    </td>
                </tr>

                <!-- Card -->
                <tr>
                    <td style="background-color: #ffffff; border-radius: 16px; padding: 48px 40px; box-shadow: 0 1px 3px rgba(0,0,0,0.06);">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">

                            <!-- Badge/Icon -->
                            <tr>
                                <td align="center" style="padding-bottom: 24px;">
                                    <div style="display: inline-block; background-color: #d1fae5; border-radius: 50%; width: 64px; height: 64px; line-height: 64px; text-align: center;">
                                        <span style="font-size: 28px;">✅</span>
                                    </div>
                                </td>
                            </tr>

                            <!-- Title -->
                            <tr>
                                <td align="center" style="font-size: 24px; font-weight: 700; color: #111827; padding-bottom: 8px; letter-spacing: -0.3px;">
                                    Account Setup Complete!
                                </td>
                            </tr>

                            <!-- Subtitle -->
                            <tr>
                                <td align="center" style="font-size: 15px; color: #6b7280; padding-bottom: 32px; line-height: 1.5;">
                                    {{ $isClient ? 'Your Restease client portal is now ready to use' : 'Your Restease account is now ready to use' }}
                                </td>
                            </tr>

                            <!-- Greeting -->
                            <tr>
                                <td style="font-size: 16px; line-height: 1.7; color: #374151; padding-bottom: 16px;">
                                    Hello{{ isset($f_name) ? ' ' . ucfirst($f_name) : '' }},
                                </td>
                            </tr>

                            <!-- Message -->
                            <tr>
                                <td style="font-size: 16px; line-height: 1.7; color: #374151; padding-bottom: 24px;">
                                    @if($isClient)
                                        Your Restease client account for St. William has been successfully set up.
                                        You can now log in to your client portal using your email address and the password you just created.
                                        <br><br>
                                        Your full client dashboard—including plan, payment, and service details—is available in the Restease mobile app.
                                    @else
                                        Your Restease account for St. William has been successfully set up.
                                        You can now log in using your email address and the password you just created.
                                        <br><br>
                                        We're excited to have you on board. If you have any questions, please don't hesitate to reach out.
                                    @endif
                                </td>
                            </tr>

                            <!-- CTA Button -->
                            <tr>
                                <td align="center" style="padding-bottom: 32px;">
                                    <a href="{{ $loginUrl ?? '#' }}"
                                       style="display: inline-block;
                                              background-color: #2563eb;
                                              color: #ffffff;
                                              text-decoration: none;
                                              padding: 14px 36px;
                                              border-radius: 8px;
                                              font-weight: 600;
                                              font-size: 16px;
                                              mso-padding-alt: 0;
                                              text-size-adjust: none;
                                              text-align: center;">
                                        {{ $isClient ? 'Go to Portal' : 'Go to Login' }}
                                    </a>
                                </td>
                            </tr>

                            <!-- Divider -->
                            <tr>
                                <td style="border-top: 1px solid #e5e7eb; padding-bottom: 24px;"></td>
                            </tr>

                            <!-- Help Text -->
                            <tr>
                                <td style="font-size: 14px; line-height: 1.6; color: #9ca3af; padding-bottom: 8px;">
                                    🕒 Account set up on {{ $setupTime ?? date('F j, Y \a\t g:i A') }}
                                </td>
                            </tr>
                            <tr>
                                <td style="font-size: 14px; line-height: 1.6; color: #9ca3af; padding-bottom: 8px;">
                                    @if($isClient)
                                        📱 The full client dashboard is in the Restease mobile app
                                    @else
                                        🔒 Your account is now secure and ready to use
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td style="font-size: 14px; line-height: 1.6; color: #9ca3af;">
                                    ❓ Need help? Reply to this email or visit our <a href="{{ $supportUrl ?? '#' }}" style="color: #6b7280; text-decoration: underline;">Support Center</a>.
                                </td>
                            </tr>

                            <!-- Fallback Login Link -->
                            @if(isset($loginUrl))
                                <tr>
                                    <td style="padding-top: 24px; font-size: 13px; color: #9ca3af; line-height: 1.6; word-break: break-all;">
                                        If the button doesn't work, copy and paste this link into your browser:<br>
                                        <a href="{{ $loginUrl }}" style="color: #6b7280; text-decoration: underline;">{{ $loginUrl }}</a>
                                    </td>
                                </tr>
                            @endif

                        </table>
                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td align="center" style="padding-top: 32px; font-size: 13px; color: #9ca3af; line-height: 1.8;">
                        <strong style="color: #6b7280;">St. William</strong><br>
                        Powered by <strong style="color: #6b7280;">Restease</strong><br><br>
                        &copy; {{ date('Y') }} St. William. All rights reserved.
                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>
