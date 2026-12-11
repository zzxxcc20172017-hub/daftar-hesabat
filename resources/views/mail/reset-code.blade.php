<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"></head>
<body style="margin:0;background:#f1f5f9;font-family:Tahoma,Arial,sans-serif;color:#0f172a">
  <table width="100%" cellpadding="0" cellspacing="0" style="padding:24px 0">
    <tr><td align="center">
      <table width="460" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:16px;padding:28px;text-align:right">
        <tr><td>
          <div style="font-size:20px;font-weight:bold;color:#0f766e;margin-bottom:14px">{{ config('app.name') }}</div>
          <p style="font-size:15px;line-height:1.8">مرحباً {{ $name }}،</p>
          <p style="font-size:15px;line-height:1.8">طلبت استعادة كلمة المرور لحسابك. استخدم هذا الرمز في التطبيق:</p>
          <div style="font-size:34px;font-weight:bold;letter-spacing:8px;text-align:center;background:#f0fdfa;border-radius:12px;padding:16px;margin:18px 0;direction:ltr">{{ $code }}</div>
          <p style="font-size:13px;color:#64748b;line-height:1.8">الرمز صالح لمدة {{ $minutes }} دقيقة. إذا لم تطلب ذلك فتجاهل هذه الرسالة، وحسابك بأمان.</p>
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
