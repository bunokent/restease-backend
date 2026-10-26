<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Set Up Your Restease Account</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f9fafb; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased; color: #1f2937;">

@php
    $roles = $roles ?? [];
    $isClient = in_array('client', $roles, true);
    $employeeRoles = array_values(array_diff($roles, ['client']));
    $accountLabel = $isClient ? 'client' : 'employee';
@endphp

<!-- Preheader (hidden preview text) -->
<div style="display: none; max-height: 0; overflow: hidden; mso-hide: all;">
    Your Restease {{ $accountLabel }} account for St. William has been created. Set up your password to get started.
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
                                    <div style="display: inline-block; background-color: #eff6ff; border-radius: 50%; width: 64px; height: 64px; line-height: 64px; text-align: center;">
                                        <span style="font-size: 28px;">👋</span>
                                    </div>
                                </td>
                            </tr>

                            <!-- Title -->
                            <tr>
                                <td align="center" style="font-size: 24px; font-weight: 700; color: #111827; padding-bottom: 8px; letter-spacing: -0.3px;">
                                    Welcome to Restease!
                                </td>
                            </tr>

                            <!-- Subtitle -->
                            <tr>
                                <td align="center" style="font-size: 15px; color: #6b7280; padding-bottom: 32px; line-height: 1.5;">
                                    Your {{ $accountLabel }} account for St. William has been created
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
                                        Your client portal account has been created by St. William. Set up your password to access your account and stay connected with us.
                                    @else
                                        Your account has been set up by the administrator. You've been assigned the following role{{ count($employeeRoles) > 1 ? 's' : '' }}:
                                    @endif
                                </td>
                            </tr>

                            <!-- Account Type / RoleName Badge -->
                            @if($isClient)
                                <tr>
                                    <td align="center" style="padding-bottom: 32px;">
                                        <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                            <tr>
                                                <td style="background-color: #eff6ff; border-radius: 20px; padding: 6px 16px; font-size: 20px; font-weight: 800; color: #1d4ed8; display: inline-block; margin: 2px 4px;">
                                                    Client Portal
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            @elseif(count($employeeRoles) > 0)
                                <tr>
                                    <td align="center" style="padding-bottom: 32px;">
                                        <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                            <tr>
                                                @foreach($employeeRoles as $role)
                                                    <td style="background-color: #f3f4f6; border-radius: 20px; padding: 6px 16px; font-size: 20px; font-weight: 800; color: #374151; display: inline-block; margin: 2px 4px;">
                                                        @if($role === 'hr_personnel')
                                                            HR Personnel
                                                       @else
                                                            {{ ucwords(str_replace('_', ' ', $role)) }}
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            @endif

                            <!-- Instruction -->
                            <tr>
                                <td style="font-size: 16px; line-height: 1.7; color: #374151; padding-bottom: 32px;">
                                    @if($isClient)
                                        Please click the button below to set up your password and access your Restease client portal.
                                    @else
                                        Please click the button below to set up your password and access your Restease account.
                                    @endif
                                </td>
                            </tr>

                            <!-- CTA Button -->
                            <tr>
                                <td align="center" style="padding-bottom: 32px;">
                                    <a href="{{ $url ?? '#' }}"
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
                                        {{ $isClient ? 'Set Up Client Account' : 'Set Up Account' }}
                                    </a>
                                </td>
                            </tr>

                            @if($isClient)
                                <!-- Mobile app note -->
                                <tr>
                                    <td style="padding-bottom: 32px;">
                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #eff6ff; border-radius: 12px;">
                                            <tr>
                                                <td style="padding: 18px 20px; font-size: 14px; line-height: 1.6; color: #374151;">
                                                    <strong style="color: #111827;">📱 Your full client dashboard is in the Restease mobile app.</strong><br>
                                                    Use this web portal to manage your account. Plan, payment, and service details will be available in the app.
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            @endif

                            <!-- Divider -->
                            <tr>
                                <td style="border-top: 1px solid #e5e7eb; padding-bottom: 24px;"></td>
                            </tr>

                            <!-- Help Text -->
                            <tr>
                                <td style="font-size: 14px; line-height: 1.6; color: #9ca3af; padding-bottom: 8px;">
                                    ⏰ This link expires in <strong style="color: #6b7280;">30 minutes</strong>
                                </td>
                            </tr>
                            <tr>
                                <td style="font-size: 14px; line-height: 1.6; color: #9ca3af; padding-bottom: 8px;">
                                    🔒 For security, this link can only be used once
                                </td>
                            </tr>
                            <tr>
                                <td style="font-size: 14px; line-height: 1.6; color: #9ca3af;">
                                    ❓ If you didn't expect this, you can safely ignore it
                                </td>
                            </tr>

                            <!-- Fallback Link -->
                            @if(isset($url))
                                <tr>
                                    <td style="padding-top: 24px; font-size: 13px; color: #9ca3af; line-height: 1.6; word-break: break-all;">
                                        If the button doesn't work, copy and paste this link into your browser:<br>
                                        <a href="{{ $url }}" style="color: #6b7280; text-decoration: underline;">{{ $url }}</a>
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
