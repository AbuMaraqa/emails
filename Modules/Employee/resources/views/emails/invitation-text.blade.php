{{-- Plain text: nothing here is read as HTML, so nothing is escaped. --}}
{!! __('Hello :name,', ['name' => $name]) !!}

{!! __(':company invites you to your employee area. There you see your details and mail accounts, and change your phone numbers, photo and links.', ['company' => $company]) !!}

{!! __('To start, choose a password from this link:') !!}
{!! $url !!}

{!! __('This link works for :days days.', ['days' => $days]) !!} {!! __('If it stops working, ask your company for a new invitation.') !!}

{!! __('If you were not expecting this invitation, ignore this e-mail.') !!}
