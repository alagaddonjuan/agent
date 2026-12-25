<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Q4I Growth Daily Digest — {{ $workspaceName }}</title>
</head>
<body style="margin:0;padding:0;background-color:#06090F;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#F8FAFC;-webkit-font-smoothing:antialiased;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#06090F;padding:28px 14px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:#0C1220;border-radius:16px;overflow:hidden;border:1px solid #1E293B;">
          <!-- Header -->
          <tr>
            <td style="background:linear-gradient(135deg,#070A10 0%,#0B3A75 65%,#3730A3 100%);background-color:#0B3A75;padding:24px 28px;border-bottom:2px solid #22C7F8;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                  <td align="left" valign="middle">
                    <img src="{{ asset('images/q4i-logo-white-sm.png') }}" alt="Q4 International" height="28" style="display:block;height:28px;width:auto;border:0;">
                  </td>
                  <td align="right" valign="middle">
                    <span style="display:inline-block;padding:5px 11px;border-radius:999px;background-color:rgba(16,185,129,0.18);border:1px solid rgba(16,185,129,0.45);color:#34D399;font-size:10.5px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;">
                      Daily Digest
                    </span>
                  </td>
                </tr>
              </table>
              <h1 style="margin:18px 0 4px;font-size:22px;font-weight:700;color:#F8FAFC;letter-spacing:-0.02em;">
                {{ $workspaceName }}
              </h1>
              <div style="font-size:12.5px;color:#CBD5E1;">
                Performance snapshot &middot; {{ $timestampWat }}
              </div>
            </td>
          </tr>

          <!-- 2x2 KPI Grid -->
          <tr>
            <td style="padding:24px 24px 10px;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                  <td width="50%" style="padding:6px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#111A2E;border:1px solid #1E293B;border-top:2px solid #22C7F8;border-radius:12px;">
                      <tr>
                        <td style="padding:16px;">
                          <div style="font-size:11px;color:#94A3B8;text-transform:uppercase;letter-spacing:0.06em;">Revenue Today</div>
                          <div style="font-size:26px;font-weight:700;color:#22C7F8;margin-top:6px;">&#8358;{{ number_format($revenueToday ?? 0, 0) }}</div>
                        </td>
                      </tr>
                    </table>
                  </td>
                  <td width="50%" style="padding:6px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#111A2E;border:1px solid #1E293B;border-top:2px solid #10B981;border-radius:12px;">
                      <tr>
                        <td style="padding:16px;">
                          <div style="font-size:11px;color:#94A3B8;text-transform:uppercase;letter-spacing:0.06em;">Total Workspace GMV</div>
                          <div style="font-size:26px;font-weight:700;color:#34D399;margin-top:6px;">&#8358;{{ number_format($revenueTotal ?? 0, 0) }}</div>
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>
                <tr>
                  <td width="50%" style="padding:6px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#111A2E;border:1px solid #1E293B;border-top:2px solid #6D5EF7;border-radius:12px;">
                      <tr>
                        <td style="padding:16px;">
                          <div style="font-size:11px;color:#94A3B8;text-transform:uppercase;letter-spacing:0.06em;">New Leads Today</div>
                          <div style="font-size:26px;font-weight:700;color:#F8FAFC;margin-top:6px;">{{ $leadsToday ?? 0 }}</div>
                        </td>
                      </tr>
                    </table>
                  </td>
                  <td width="50%" style="padding:6px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#111A2E;border:1px solid #1E293B;border-top:2px solid #0878F8;border-radius:12px;">
                      <tr>
                        <td style="padding:16px;">
                          <div style="font-size:11px;color:#94A3B8;text-transform:uppercase;letter-spacing:0.06em;">Messages Exchanged</div>
                          <div style="font-size:26px;font-weight:700;color:#F8FAFC;margin-top:6px;">{{ $messagesToday ?? 0 }}</div>
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Attention Bar -->
          <tr>
            <td style="padding:8px 30px 24px;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#070A10;border:1px solid #1E293B;border-radius:12px;">
                <tr>
                  <td align="center" style="padding:14px 8px;border-right:1px solid #1E293B;">
                    <div style="font-size:18px;font-weight:700;color:#F59E0B;">{{ $approvalsPending ?? 0 }}</div>
                    <div style="font-size:11px;color:#94A3B8;margin-top:2px;">Pending Approvals</div>
                  </td>
                  <td align="center" style="padding:14px 8px;border-right:1px solid #1E293B;">
                    <div style="font-size:18px;font-weight:700;color:#22C7F8;">{{ $scheduledPromo ?? 0 }}</div>
                    <div style="font-size:11px;color:#94A3B8;margin-top:2px;">Scheduled SMS</div>
                  </td>
                  <td align="center" style="padding:14px 8px;">
                    <div style="font-size:18px;font-weight:700;color:#EF4444;">{{ $escalationsOpen ?? 0 }}</div>
                    <div style="font-size:11px;color:#94A3B8;margin-top:2px;">Open VIPs</div>
                  </td>
                </tr>
              </table>

              <div style="text-align:center;margin-top:24px;">
                <a href="{{ $dashboardUrl ?? url('/app') }}" target="_blank" rel="noopener" style="display:inline-block;padding:13px 26px;background-color:#0878F8;color:#FFFFFF;font-size:14px;font-weight:700;text-decoration:none;border-radius:10px;">
                  Open Q4I Growth Dashboard &rarr;
                </a>
              </div>
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="background-color:#070A10;padding:16px 28px;border-top:1px solid #1E293B;text-align:center;font-size:11.5px;color:#64748B;">
              Q4I Growth &middot; Executive Daily Digest &middot; Paid leads to date: <strong style="color:#34D399;">{{ $paidTotal ?? 0 }}</strong>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
