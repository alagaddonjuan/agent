<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{{ $headline ?? $brandName }}</title>
</head>
<body style="margin:0;padding:0;background-color:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1F2937;-webkit-font-smoothing:antialiased;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F1F5F9;padding:28px 14px;">
    <tr>
      <td align="center">
        <!-- Main Container -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #E2E8F0;box-shadow:0 12px 32px rgba(7,10,16,0.08);">
          <!-- Dark Q4I Header -->
          <tr>
            <td style="background:linear-gradient(135deg,#070A10 0%,#0B3A75 100%);background-color:#070A10;padding:24px 28px;border-bottom:3px solid #22C7F8;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                  <td align="left" valign="middle">
                    <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International" height="28" style="display:block;height:28px;width:auto;border:0;">
                  </td>
                  <td align="right" valign="middle">
                    <span style="display:inline-block;padding:5px 11px;border-radius:999px;background-color:rgba(34,199,248,0.16);border:1px solid rgba(34,199,248,0.42);color:#22C7F8;font-size:11px;font-weight:700;letter-spacing:0.04em;text-transform:uppercase;">
                      {{ $workspaceName ?? 'Q4I Growth' }}
                    </span>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Body Content -->
          <tr>
            <td style="padding:32px 28px 26px;">
              @if(!empty($eyebrow))
                <div style="display:inline-block;margin-bottom:12px;padding:4px 10px;border-radius:999px;background-color:#EFF6FF;border:1px solid #BFDBFE;color:#0878F8;font-size:11px;font-weight:700;letter-spacing:0.05em;text-transform:uppercase;">
                  {{ $eyebrow }}
                </div>
              @endif

              <h1 style="margin:0 0 16px;font-size:23px;line-height:1.25;font-weight:700;color:#0F172A;letter-spacing:-0.02em;">
                {{ $headline ?? ($workspaceName ?? 'Hello from Q4I') }}
              </h1>

              <div style="font-size:15px;line-height:1.68;color:#334155;">
                @foreach(preg_split('/\r\n\r\n|\n\n/', trim($bodyText ?? '')) as $paragraph)
                  @if(trim($paragraph) !== '')
                    <p style="margin:0 0 14px;">{!! nl2br(e(trim($paragraph))) !!}</p>
                  @endif
                @endforeach
              </div>

              @if(!empty($highlightText))
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:18px 0 22px;background-color:#F8FAFC;border:1px solid #E2E8F0;border-left:4px solid #0878F8;border-radius:10px;">
                  <tr>
                    <td style="padding:14px 16px;">
                      <div style="font-size:11px;font-weight:700;color:#0878F8;text-transform:uppercase;letter-spacing:0.06em;margin-bottom:4px;">Pricing &amp; Trust Snapshot</div>
                      <div style="font-size:13.5px;line-height:1.5;color:#1F2937;font-weight:500;">{{ $highlightText }}</div>
                    </td>
                  </tr>
                </table>
              @endif

              <!-- Action Buttons -->
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 8px;">
                <tr>
                  @if(!empty($ctaUrl))
                    <td style="padding-right:10px;padding-bottom:10px;">
                      <a href="{{ $ctaUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:13px 22px;background-color:#0878F8;color:#FFFFFF;font-size:14px;font-weight:700;text-decoration:none;border-radius:10px;">
                        {{ $ctaLabel ?? 'Get Started Free' }} &rarr;
                      </a>
                    </td>
                  @endif
                  @if(!empty($waUrl))
                    <td style="padding-bottom:10px;">
                      <a href="{{ $waUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:12px 20px;background-color:#ECFDF5;border:1px solid #10B981;color:#047857;font-size:14px;font-weight:700;text-decoration:none;border-radius:10px;">
                        Chat on WhatsApp &rarr;
                      </a>
                    </td>
                  @endif
                </tr>
              </table>

              <p style="margin:18px 0 0;font-size:12.5px;line-height:1.55;color:#64748B;">
                Just reply directly to this email if you'd like our Lagos team to set this up with you in 2 minutes.
              </p>
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="background-color:#070A10;padding:20px 28px;border-top:1px solid #1E293B;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                  <td style="font-size:12px;line-height:1.6;color:#94A3B8;">
                    <strong style="color:#F8FAFC;">Q4 International Limited</strong><br>
                    10A Dolo Oyekan Street, Lekki Phase 1, Lagos &middot; Catonsville, MD, USA<br>
                    <a href="https://q4iltd.com" style="color:#22C7F8;text-decoration:none;">q4iltd.com</a>
                    &nbsp;&middot;&nbsp;
                    <a href="{{ $productUrl ?? 'https://q4iltd.com' }}" style="color:#22C7F8;text-decoration:none;">{{ $workspaceName ?? 'Q4I Growth' }}</a>
                  </td>
                </tr>
                <tr>
                  <td style="padding-top:10px;font-size:11px;color:#64748B;">
                    Sent via Q4I Growth. If you prefer not to receive updates, simply reply &ldquo;STOP&rdquo; and we'll remove your address immediately.
                  </td>
                </tr>
              </table>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
