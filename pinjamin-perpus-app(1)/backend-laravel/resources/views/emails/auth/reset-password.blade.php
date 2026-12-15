<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password - PinjamIn Perpus</title>
</head>
<body style="margin:0;padding:0;background-color:#F7FAF0;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#2C3033;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F7FAF0;padding:32px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:540px;background-color:#FFFFFF;border-radius:16px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.05);border:1px solid #DEE3DE;">
          <!-- Header Branding -->
          <tr>
            <td style="padding:28px 32px;background:linear-gradient(135deg, #B71C1C 0%, #D32F2F 100%);color:#FFFFFF;">
              <h1 style="margin:0;font-size:22px;font-weight:800;letter-spacing:-0.5px;">PinjamIn Perpus</h1>
              <p style="margin:4px 0 0;font-size:13px;opacity:0.9;">Pemberitahuan Keamanan Akun</p>
            </td>
          </tr>
          <!-- Body Content -->
          <tr>
            <td style="padding:32px;">
              <h2 style="margin:0 0 12px;font-size:19px;color:#131613;font-weight:700;">Halo, {{ $name }} 👋</h2>
              <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#636669;">
                Kami menerima permintaan untuk mereset kata sandi akun <strong>PinjamIn Perpus</strong> Anda. Gunakan kode 6 digit berikut:
              </p>

              <!-- OTP Box -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:24px 0;">
                <tr>
                  <td align="center" style="background-color:#FFF8F8;border:2px dashed #D32F2F;border-radius:12px;padding:18px 24px;">
                    <div style="font-size:34px;font-weight:800;letter-spacing:8px;color:#B71C1C;font-family:Consolas,monospace;">
                      {{ $otp }}
                    </div>
                  </td>
                </tr>
              </table>

              <p style="margin:0 0 8px;font-size:13px;color:#636669;line-height:1.5;">
                ⏱️ Kode di atas berlaku selama <strong>5 menit</strong>.
              </p>
              <div style="background-color:#FFF3CD;border-left:4px solid #FFA000;padding:12px 16px;border-radius:4px;margin:20px 0;">
                <p style="margin:0;font-size:12px;color:#856404;line-height:1.5;">
                  <strong>Peringatan Keamanan:</strong> Jangan pernah membagikan kode ini kepada siapapun, termasuk pihak perpustakaan. Tim kami tidak pernah meminta kode OTP Anda.
                </p>
              </div>
              <p style="margin:0;font-size:12px;color:#9E9E9E;line-height:1.5;">
                Jika Anda tidak meminta pengaturan ulang kata sandi, abaikan email ini. Akun Anda tetap aman.
              </p>
            </td>
          </tr>
          <!-- Footer -->
          <tr>
            <td style="padding:20px 32px;background-color:#FAFAFA;border-top:1px solid #EEEEEE;font-size:12px;color:#9E9E9E;text-align:center;">
              &copy; {{ date('Y') }} PinjamIn Perpus. Hak Cipta Dilindungi Undang-Undang.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
