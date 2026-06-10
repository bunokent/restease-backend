<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Set Up Your Employee Account</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f3f4f6; font-family: Arial, sans-serif; color: #111827;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f3f4f6; padding: 40px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="background-color: #ffffff; border-radius: 12px; padding: 32px; border-collapse: collapse;">
                    <tr>
                        <td align="center">
                            <img src="{{ asset('st-william-logo.svg') }}" alt="{{ config('app.name') }}" width="200" height="200" style="display: block; border: none; outline: none; text-decoration: none;">
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="font-size: 22px; font-weight: bold; color: #1f2937; padding-bottom: 12px;">
                            Set Up Your Employee Account
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="font-size: 16px; line-height: 1.6; color: #374151; padding-bottom: 16px;">
                            Hello,
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="font-size: 16px; line-height: 1.6; color: #374151; padding-bottom: 24px;">
                            Your account has been created by the administrator.<br>
                            You have been assigned as <strong> {{ implode(' and ', $roles)  }}</strong> <br>
                            Please click the button below to set up your account and create your password.
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding-bottom: 24px;">
                            <a href="{{ $url }}" 
                               style="display: inline-block; background-color: #3b82f6; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 6px; font-weight: 500; font-size: 16px;">
                                Set Up Account
                            </a>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="font-size: 16px; line-height: 1.6; color: #374151; padding-bottom: 8px;">
                            This link will expire in <strong>30 minutes</strong>.<br>
                            If you did not expect this email, you can safely ignore it.
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding-top: 32px; font-size: 13px; color: #9ca3af;">
                            Thank you,<br>
                            {{ config('app.name') }}<br><br>
                            © {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>