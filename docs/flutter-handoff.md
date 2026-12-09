# RAVEST — Flutter Developer Handoff (Firebase / FCM / Realtime)

> كل اللي الموبايل محتاجه للتكامل مع الإشعارات والـ realtime. الباك إند جاهز — الفاضل-config من ناحيتك + كود فلاتر.

---

## 1) إعداد Firebase في التطبيق (Flutter side)

### المتطلبات
- `firebase_core` + `firebase_messaging` (+ `flutter_local_notifications` للـ foreground display لو حابب)
- ملفات التكوين من Firebase Console:
  - **Android**: `google-services.json` → `android/app/`
  - **iOS**: `GoogleService-Info.plist` → `ios/Runner/` (+ تفعيل Push Notifications capability في Xcode)

### الـ token lifecycle
```dart
// بعد تسجيل الدخول + عند كل token refresh
final token = await FirebaseMessaging.instance.getToken();
await api.post('/auth/devices', {
  'fcm_token': token,
  'platform': 'android',        // ios | android | web
  'device_id': deviceInfo.id,   // اختياري — معرّف ثابت للجهاز
});

FirebaseMessaging.instance.onTokenRefresh.listen((t) => /* re-register */);
```

### تسجيل الخروج
```
DELETE /api/v1/auth/devices/{device_id_db}   // auth:sanctum
// أو: POST /auth/logout مع device_id في الـ body — بيمسح جهاز المستخدم الحالي بس
```

---

## 2) ربط الباك إند بـ Firebase (مهمتك أنت)

الباك إند بيستخدم **FCM HTTP v1** (الـ legacy server key ميت — مش هتشتغل).

### الخطوات
1. Firebase Console → Project Settings → **Service accounts** → Generate new private key
2. حط الملف في أحد المكانين على السيرفر:

```bash
# الخيار أ (الأسهل):
cp service-account.json storage/app/firebase-service-account.json
# + في .env:
FCM_CREDENTIALS_PATH=storage/app/firebase-service-account.json

# الخيار ب (لو مفيش filesystem على الـ host):
FCM_CREDENTIALS_JSON='{"type":"service_account",...}'   # الـ JSON كله في env
```

3. تأكد إن `QUEUE_CONNECTION` شغال — الإشعارات بتتبعت async عبر `SendFcmNotification` job
4. بدون credentials الـ jobs بتتخطى الإرسال بسجل `FCM skipped` في الـ log — يعني التطبيق مش هيقع، بس مفيش push

---

## 3) عقد الـ API للجهاز

| Endpoint | Method | Auth | Body |
|---|---|---|---|
| `/api/v1/auth/devices` | POST | Bearer | `{fcm_token, platform, device_id?}` |
| `/api/v1/auth/devices` | GET | Bearer | قائمة أجهزة المستخدم |
| `/api/v1/auth/devices/{id}` | DELETE | Bearer | مسح جهاز (logout cleanup) |

**Rules مهمة:**
- `fcm_token` واحد = جهاز واحد — لو التوكن مسجل لمستخدم تاني → **409**
- التوكن **مش بيرجع في الـ response** (أمان) — الراجع `id, platform, device_id, last_used_at`
- الـ backend بيمسح التوكن تلقائيًا لو FCM رجّع `invalid_token` (تطبيق اتمسح)

---

## 4) شكل إشعار الـ Push

الإشعار بييجي localized حسب `user.locale` (`ar`/`en`):

```json
{
  "notification": { "title": "...", "body": "..." },
  "data": {
    "notification_id": "123",
    "type": "order_status_changed",   // نوع الحدث — للـ routing في التطبيق
    ...custom data
  }
}
```

**أنواع الإشعارات المتوقعة** (من `Modules/Notifications`): order status, driver assigned, payout, broadcast من الأدمن... راجع `docs/apis.md` و `docs/enums-list.md` للقيم الدقيقة.

**Foreground handling**: لو عايز تعرض notification وأنت في التطبيق، `firebase_messaging` foreground stream + `flutter_local_notifications`.

---

## 5) Realtime — Laravel Reverb (بديل/مكمّل للـ push)

الباك إند فيه **WebSockets** عبر Reverb (Pusher protocol) للتحديثات اللحظية:

| الحدث | القناة | متى |
|---|---|---|
| `OrderStatusChanged` | `private-order.{order_id}` | أي تغيير حالة طلب |
| `DriverLocationUpdated` | `private-order.{order_id}` | تحديث موقع الكابتن أثناء التوصيل |

### إعداد Flutter
- مكتبة `pusher_channels_flutter` (أو أي Pusher-compatible client)
- الاتصال: `ws(s)://{REVERB_HOST}:{REVERB_PORT}/app/{REVERB_APP_KEY}`
- القنوات **private** → لازم auth: `POST /api/broadcasting/auth` مع `Bearer {token}` + `{socket_id, channel_name}`

### Env المطلوبة على السيرفر
```bash
REVERB_APP_KEY=...        # من=reverb:install
REVERB_APP_SECRET=...
REVERB_APP_ID=...
REVERB_HOST=api.ravest.com   # أو IP
REVERB_PORT=443
REVERB_SCHEME=https          # لو ورا nginx/SSL
BROADCAST_CONNECTION=reverb
```

> Reverb server يتشغل: `php artisan reverb:start` (أو كـ service). الـ port 8080 default — حطه ورا nginx بنفس الـ domain بـ path أو subdomain.

---

## 6) Checklist التسليم

- [ ] `google-services.json` + `GoogleService-Info.plist` في التطبيق
- [ ] `firebase_messaging` initialized + token → `POST /auth/devices` بعد login
- [ ] `onTokenRefresh` → re-register
- [ ] logout → `DELETE /auth/devices/{id}` أو logout مع `device_id`
- [ ] FCM data payload → routing logic (`type` field)
- [ ] (اختياري) Reverb client + private channel auth + subscribe `order.{id}`
- [ ] اختبار end-to-end: أدمن يبعت broadcast → إشعار يوصل على جهاز حقيقي

---

## ملاحظات

- الـ API base: `https://api.ravest.com/api/v1` (أو staging URL)
- كل requests محتاجة `Authorization: Bearer {sanctum_token}` ما عدا auth endpoints
- التوثيق الكامل للـ endpoints: `docs/apis.md` · العقود: `docs/api-contracts.md`
