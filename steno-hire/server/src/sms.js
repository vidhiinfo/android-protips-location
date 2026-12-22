// Sends one-time login codes by SMS. Choose a provider with SMS_PROVIDER:
//   console : prints the code in the server log (development only, refused when NODE_ENV=production)
//   msg91   : MSG91 Flow API (India, DLT-approved template)   needs MSG91_AUTH_KEY, MSG91_TEMPLATE_ID
//   twilio  : Twilio Messages API                              needs TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_FROM
export const provider = (process.env.SMS_PROVIDER || 'console').toLowerCase();
const production = process.env.NODE_ENV === 'production';

/** True when codes can actually reach users. */
export function smsReady() {
  if (provider === 'console') return !production;
  if (provider === 'msg91') return !!(process.env.MSG91_AUTH_KEY && process.env.MSG91_TEMPLATE_ID);
  if (provider === 'twilio') return !!(process.env.TWILIO_ACCOUNT_SID && process.env.TWILIO_AUTH_TOKEN && process.env.TWILIO_FROM);
  return false;
}

/** Sends `code` to `phone` (E.164, e.g. +919876543210). Throws on failure. */
export async function sendOtpSms(phone, code, minutes) {
  const text = `${code} is your StenoHire login code. It expires in ${minutes} minutes. Do not share it with anyone.`;

  if (provider === 'console') {
    console.log(`[sms:console] ${phone}: ${text}`);
    return;
  }

  if (provider === 'msg91') {
    // The template's variable holding the code, e.g. ##otp## in the DLT template text.
    const variable = process.env.MSG91_OTP_VAR || 'otp';
    const res = await fetch('https://control.msg91.com/api/v5/flow', {
      method: 'POST',
      headers: { authkey: process.env.MSG91_AUTH_KEY, 'content-type': 'application/json', accept: 'application/json' },
      body: JSON.stringify({
        template_id: process.env.MSG91_TEMPLATE_ID,
        short_url: '0',
        recipients: [{ mobiles: phone.replace(/^\+/, ''), [variable]: code }],
      }),
      signal: AbortSignal.timeout(10_000),
    });
    const body = await res.json().catch(() => ({}));
    if (!res.ok || body.type === 'error') throw new Error(`MSG91 error ${res.status}: ${body.message || 'unknown'}`);
    return;
  }

  if (provider === 'twilio') {
    const sid = process.env.TWILIO_ACCOUNT_SID;
    const res = await fetch(`https://api.twilio.com/2010-04-01/Accounts/${sid}/Messages.json`, {
      method: 'POST',
      headers: {
        authorization: 'Basic ' + Buffer.from(`${sid}:${process.env.TWILIO_AUTH_TOKEN}`).toString('base64'),
        'content-type': 'application/x-www-form-urlencoded',
      },
      body: new URLSearchParams({ To: phone, From: process.env.TWILIO_FROM, Body: text }),
      signal: AbortSignal.timeout(10_000),
    });
    if (!res.ok) {
      const body = await res.json().catch(() => ({}));
      throw new Error(`Twilio error ${res.status}: ${body.message || 'unknown'}`);
    }
    return;
  }

  throw new Error(`Unknown SMS_PROVIDER "${provider}"`);
}
