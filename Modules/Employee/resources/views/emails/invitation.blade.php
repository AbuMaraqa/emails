{{-- Inline styles and tables: mail clients ignore style sheets. The direction follows the language. --}}
@php($dir = \App\Support\Locales::isRtl() ? 'rtl' : 'ltr')
@php($align = $dir === 'rtl' ? 'right' : 'left')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Invitation from :company to the employee area', ['company' => $company]) }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f4f6;">
<table role="presentation" dir="{{ $dir }}" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f3f4f6;padding:32px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" dir="{{ $dir }}" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background-color:#ffffff;border-radius:12px;">
                <tr>
                    <td align="{{ $align }}" style="padding:32px;font-family:Tahoma,Arial,sans-serif;font-size:16px;line-height:1.8;color:#1f2937;text-align:{{ $align }};">
                        <p style="margin:0 0 16px;font-weight:bold;">{{ __('Hello :name,', ['name' => $name]) }}</p>
                        <p style="margin:0 0 16px;">{{ __(':company invites you to your employee area. There you see your details and mail accounts, and change your phone numbers, photo and links.', ['company' => $company]) }}</p>
                        <p style="margin:0 0 24px;">{{ __('To start, choose a password from this button:') }}</p>
                        <p style="margin:0 0 24px;">
                            <a href="{{ $url }}" style="display:inline-block;padding:12px 28px;background-color:#1B2A5E;border-radius:8px;color:#ffffff;font-weight:bold;text-decoration:none;">{{ __('Choose a password') }}</a>
                        </p>
                        <p style="margin:0 0 16px;">{{ __('This link works for :days days.', ['days' => $days]) }} {{ __('If it stops working, ask your company for a new invitation.') }}</p>
                        <p style="margin:0 0 16px;font-size:14px;color:#6b7280;">{{ __('If you were not expecting this invitation, ignore this e-mail.') }}</p>
                        <p style="margin:0;border-top:1px solid #e5e7eb;padding-top:16px;font-size:13px;color:#6b7280;">
                            {{ __('If the button does not open, copy this link into your browser:') }}<br>
                            <a href="{{ $url }}" dir="ltr" style="color:#1B2A5E;word-break:break-all;">{{ $url }}</a>
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
