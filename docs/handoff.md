# Softnite CRM — Handoff (29 Nov 2026 तक)

यह फ़ाइल बताती है कि अब तक क्या बना, live पर क्या है, मेरी तरफ़ से क्या बाकी है और आपकी (owner की) तरफ़ से क्या बाकी है।
विस्तार से हर माँग की स्थिति: [`requirements-gap-list.md`](requirements-gap-list.md)।

---

## 1. Software क्या है, कहाँ है

| | |
|---|---|
| Product | Call Center + CRM, ERP से अलग, packages के साथ बेचने के लिए |
| Live | **https://crm.softnite.in** · Master login **crm@softnite.in** |
| Code | `C:\erp\softnite-crm` (git, branch `main`, सिर्फ़ इसी computer पर; GitHub पर नहीं) |
| Stack | Laravel 13, PHP 8.3, MySQL 8, Inertia + Vue 3 + TypeScript, Tailwind 4 |
| Database | central `softnite_crm` + हर Admin का अपना database `crm_t_{code}` |
| भाषाएँ | English default + 11 भारतीय भाषाएँ (`lang/*.json`); हर व्यक्ति अपनी भाषा खुद चुनता है |
| Look | सफ़ेद + लाल `#F23E31`, Rubik font |

**कौन क्या करता है**

| Role | कहाँ | काम |
|---|---|---|
| Master Admin (Softnite) | `/master` | Admins, packages, मोबाइल नंबर, billing, Softnite staff, paid services (LiveKit, Sarvam) |
| Admin / sub-admin | `/admin` | agents, partners, नंबर, incoming call flow, campaigns, leads, calls, reports, payroll, accounts, training, WhatsApp |
| Partner (client company) | `/partner` | service requests, campaigns, leads, reports, chat/group chat, videos, छुट्टी मंज़ूरी, बिल |
| Agent | `/agent` (phone app) | leads, Call Now, नतीजा, incoming, campaigns, attendance, salary, training, chat |

---

## 2. अब तक क्या बना (समय के क्रम में)

| तारीख | Commit | क्या बना |
|---|---|---|
| 14–15 Nov | शुरुआत … `25603bb`, `f54ab81` | Master → Admin → agents, अलग database, leads (Excel, Facebook, IndiaMART, JustDial, Google), VI webhooks, IVR keys, campaigns + script हर भाषा में, quality score, AI scoring (Deepgram + Claude), chat, leave, notices, video call (WebRTC) |
| 15–16 Nov | `8834f47`, `1969f2d`, `0eee0ca`, `23247bc`, `c0abf42` | Wallet (GST बिल + Razorpay), video call का पैसा wallet से, Softnite payroll वाले agents, logo, 2-step + trust computer, दाम (human/AI agent, per minute), "सब wallet से" billing, Zoho Books |
| 22 Nov | `f502ff9` … `751eb5c` | आपकी 10 points वाली bug file, PIN से state, मोबाइल नंबर Master के, incoming call flow, welcome audio, hold music, hold / transfer, call के सारे steps |
| 22 Nov | `f1bcf03` | Live server के लिए तैयारी: Master password command, security check, headers, install guide, ZIP और push script |
| 22 Nov | `bf31378` … `c92d767` | `requirements.pdf` पूरा: services, agent/partner ID, sub-admin menu, holidays, payroll, remittance, TDS, documents, partner portal, reports, 5×20 score, alerts, agent app, training videos, app banner, 12 भाषाएँ |
| 22 Nov रात | `fd6e337` | Admin training (PDF/audio/video, भाषा अनुसार), recording दूसरी भाषा में (Sarvam), WhatsApp (हर Admin का Meta), phone push, expire पर सिर्फ़ Renew, wallet से renew, सालाना maintenance |
| 22 Nov रात | `3074bd6` | Group video call (LiveKit), Master → Paid services में दाम, wallet से कटौती API के हिसाब से, पहले साल का maintenance भी |
| 23 Nov | `a4d7955` | Push script अब SSH key `softnite_key` से login करता है |

**Tests:** 205 tests, सब पास (test database `crm_test_*` पर, असली data कभी नहीं)।
**Code पढ़ने लायक:** लाइनें 130 अक्षर तक, हर हिस्से की README (`app/Services/README.md`, `app/Telephony/README.md`)।

---

## 3. Live server की स्थिति

| | |
|---|---|
| Server | `103.139.75.99`, SSH port **2283** (22 बंद है) |
| User / folder | `crm-softnite` · `/home/crm-softnite/public_html` |
| Live पर code | commit **45f451a** (11 Dec को owner ने push script से भेजा; पहले 3074bd6, ZIP से 23 Nov) |
| बाहर से जाँचा (23 Nov) | `/up` 200, `/login` 200, `/.env` 404, PHP 8.3, scheduler हर मिनट |
| Security check में बाकी | `VI_ALLOWED_IPS` खाली, Master पर 2-step नहीं |
| Push की setting | `deploy/server.json` (git में नहीं), आख़िरी push का निशान `deploy/.last-pushed` = 45f451a |

**Live पर बदलाव कैसे जाता है**

```powershell
powershell -ExecutionPolicy Bypass -File "C:\erp\softnite-crm\deploy\push-to-server.ps1"
```

- सिर्फ़ आख़िरी commit के बदले हुए files जाते हैं; `.env`, storage, tests, docs कभी नहीं।
- Key `%USERPROFILE%\.ssh\softnite_key` से login; उसका passphrase आप खुद दो बार टाइप करेंगे। Key न हो तो SSH password।
- Server पर अपने-आप: `migrate`, `tenants:migrate`, `optimize`।
- नियम: push सिर्फ़ आपके कहने पर।

**Local backups:** `C:\erp\crm-backup\` (हर बड़े बदलाव से पहले का `mysqldump`)।

---

## 4. मेरी तरफ़ (developer) से बाकी

### 4.1 असली API के साथ जाँच (live पर, key मिलने के बाद)

अभी ये सब सिर्फ़ नकली जवाबों से जाँचे हैं:

- [ ] Vodafone Idea: dial / attended / post / missed webhooks, recording खुलना, IVR (`hooks/ivr`), Call Now (click-to-call), hold / transfer
- [ ] Razorpay: payment link, webhook, "I have paid"
- [ ] Zoho Books में बिल जाना
- [ ] Email (SMTP): बिल, सूचनाएँ
- [ ] WhatsApp (Meta): template, test message, सूचनाएँ
- [ ] Phone push (Android Chrome, iPhone home screen app)
- [ ] Sarvam: recording दूसरी भाषा में (Assamese में सिर्फ़ text, आवाज़ नहीं)
- [ ] LiveKit: असली group video call
- [ ] Live testing ख़त्म होने पर test data हटाना: `php artisan crm:clear-test-data {admin}` (users और settings रहते हैं)

### 4.2 बनाना बाकी

- [ ] **कई operator (Airtel, Vodafone Idea) और switch:** API मिलने पर। जगह: `app/Telephony/Operators` + `config/crm.php`।
- [ ] **आपकी live bug file:** आप live पर चलाकर जो भेजेंगे।
- [ ] Plan और reference files की वो चीज़ें जो अभी नहीं हैं (runo / squad से): team status कब से, 10 सेकंड बाद अगली lead अपने-आप, Google Calendar, lead pipeline board, custom lead fields, overdue follow-up सूची, duplicate जोड़ना, 5 मिनट में call न हो तो अगला agent, agent की ड्यूटी के दिन/घंटे, conference, voicemail, sticky agent, blacklist/VIP, break के कारण, team leader, campaign funnel, scheduled reports, trial, reseller। **इनमें से क्या चाहिए, आप बताएँगे।**

### 4.3 पता है, अभी ठीक नहीं

- [x] 2-step verification चालू करते समय भी अब password पूछा जाता है (11 Dec)।
- [x] Agent fees और GST बिल के अंकों के tests बन गए: `AgentFeeTest`, `BillNumbersTest` (11 Dec)।
- [ ] 189 वाक्य सिर्फ़ English में हैं (11 Dec गिने): ज़्यादातर Master की स्क्रीन (सिर्फ़ Softnite देखता है), करीब 45 Admin → WhatsApp setup के। Master English में ठीक है या नहीं, आप बताएँगे।
- [ ] Group video call रिकॉर्ड नहीं होती (PDF में भी नहीं माँगा था)।
- [ ] Training file का अपने-आप अनुवाद नहीं होता; हर भाषा की file अलग डालनी होती है।
- [ ] "हर agent को कम से कम 2 नंबर" लागू नहीं (आपने 22 Nov को ठीक कहा)।
- [x] Push script अब temporary copy `C:\erp\_softnite-crm-push-<commit>` में बनाता है, `%TEMP%` में नहीं ("MY PC" वाले user folder का छोटा नाम `MYPC~1` PowerShell 5.1 में नहीं चलता), 45f451a।

---

## 5. आपकी (owner) तरफ़ से बाकी

### 5.1 अभी

- [ ] `crm@softnite.in` से login → password बदलें → **2-step verification चालू** करें।
- [ ] Master → **Billing settings**: GSTIN, state, पता, bill prefix, **SAC (998314, CA से पक्का करें)**, GST %, Razorpay key + secret + webhook secret (webhook URL वहीं दिखता है), Zoho (चाहें तो)।
- [ ] Master → **Packages**: दाम (human/AI agent, per minute, extra नंबर) और **सालाना maintenance** (0 = बिल नहीं)।
- [ ] Master → **Paid services**: LiveKit (cloud.livekit.io, मुफ़्त plan) और Sarvam (dashboard.sarvam.ai) की key, और दोनों के दाम (अभी 0 = कुछ नहीं कटेगा)।
- [ ] Master → Mobile numbers: VI के नंबर डालें।
- [ ] एक **test Admin** बनाएँ → नंबर दें → agent और partner बनाएँ → पूरा चलाकर देखें।
- [ ] गड़बड़ी की एक **bug file** (screenshot के साथ) भेजें।

### 5.2 Vodafone Idea से

- [ ] उन्हें server IP **103.139.75.99** दें; उनके server के IP लें (`.env` → `VI_ALLOWED_IPS`, तब तक उनकी calls दर्ज नहीं होंगी)।
- [ ] Admin → Settings में दिखने वाले 4 webhook URL और IVR URL उन्हें दें।
- [ ] माँगें: **click-to-call API** (Call Now), **hold / transfer API**, **IVR API**, recording खोलने का तरीका (login/auth)।
- [ ] बाद में: Airtel की API।

### 5.3 Server team से

- [ ] `crm-softnite` user पर **सिर्फ़ key से login** (password login बंद)।
- [ ] **रोज़ का backup** पक्का करें: सारे database (`softnite_crm` + हर `crm_t_*`), `storage/app`, `.env` की एक सुरक्षित copy; 14 दिन।
- [ ] SMTP (email) की details `.env` में भरी हैं या नहीं, पक्का करें।
- [ ] (बाद में, ज़रूरत हो तो) TURN server, ताकि सख़्त network में भी आमने-सामने वाली video call चले।

### 5.4 हर Admin के लिए (live चलने पर)

- [ ] WhatsApp: Meta Business में number, permanent token, **Utility template** (2 variables) बनवाकर approve करवाना → Admin → WhatsApp में डालना।
- [ ] Facebook / IndiaMART / Google lead की keys (Admin → Settings)।

### 5.5 आपके फ़ैसले बाकी

- [ ] Section 4.2 की सूची में से कौन-सी चीज़ें बनानी हैं।
- [ ] आमने-सामने वाली video call का ₹ प्रति मिनट हर Admin के लिए (Admins → Wallet)।

---

## 6. काम के नियम (अगले developer / session के लिए)

- जवाब **हिंदी (देवनागरी)** में; code और फ़ाइलें English में, आसान शब्दों में।
- हर बदलाव: पढ़ने लायक code + tests पास (`vendor\bin\phpunit`, test database `crm_test_*`)। आपका असली data कभी नहीं छूना।
- "हो गया" तभी कहना जब tests पास हों **और** स्क्रीन हाथ से चलाई हो (computer + phone width)।
- नए वाक्य `t()` / `__()` से, और सभी 12 भाषाओं की `lang/*.json` में।
- Live पर push सिर्फ़ owner के कहने पर; password / key कभी chat में नहीं।
- Owner के फ़ैसले PDF से ऊपर: website control नहीं चाहिए (ERP में है); सब पैसा wallet से, सिर्फ़ सालाना maintenance का बिल; पहला साल भी पैसे वाला।

**Test server (सिर्फ़ इसी computer पर):** `scripts\serve-test.cmd` → http://localhost:8101, test database पर।
Logins: `master@qa.test` / `admin@qa.test` (password `qa-password-1`), agents `QA-A1` / `QA-A2` (`agent-pass`), partner `partner@qa.test` (`portal-pass`)।
Tests चलाने से test database नया बनता है; फिर से sample data चाहिए तो scratchpad की `sample.php` / `sample2.php`।
