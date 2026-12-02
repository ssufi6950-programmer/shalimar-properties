# WhatsApp Cloud API & Webhook Guide — Shalimar Properties

Yeh document tafseel se batata hai ke **Shalimar Properties** ke platform par WhatsApp OTP delivery, Meta Graph API aur Webhook system kis tarah live kaam kar raha hai.

---

## 1. System Overview & Architecture

Jab koi user `https://shalimarproperties.com/public/customer/login` par ja kar apna mobile number enter karta hai, to message ka lifecycle 2 phases me divide hota hai:

```mermaid
sequenceDiagram
    autonumber
    actor User as Client / Customer
    participant Web as Shalimar Web (/customer/login)
    participant Meta as Meta Graph API (WhatsApp)
    participant DB as MySQL DB (whatsapp_logs)
    participant Hook as Webhook Controller (/webhooks/whatsapp)

    %% Phase 1: Outbound OTP
    Note over User,Meta: Phase 1: OTP Send & Immediate Logging
    User->>Web: Mobile & CNIC submit
    Web->>Meta: POST /messages (Template: temp, OTP: 123456)
    Meta-->>Web: HTTP 200 {"messages":[{"id":"wamid.HBgM..."}]}
    Web->>DB: INSERT into whatsapp_logs (wamid, status='200', otp, payload, responce)
    Web-->>User: "Verification code sent to your WhatsApp"

    %% Phase 2: Delivery Event
    Note over Meta,Hook: Phase 2: User Mobile Receives Message (Double Tick)
    Meta->>User: Message deliver hua (✓✓ Grey Tick)
    Meta->>Hook: POST /webhooks/whatsapp (status='delivered', id='wamid.HBgM...')
    Hook->>DB: UPDATE whatsapp_logs SET status='delivered' WHERE wamid='wamid.HBgM...'
    Hook-->>Meta: HTTP 200 EVENT_RECEIVED

    %% Phase 3: Read Event
    Note over Meta,Hook: Phase 3: User Opens Message (Blue Tick)
    User->>User: Chat open ki (✓✓ Blue Tick)
    Meta->>Hook: POST /webhooks/whatsapp (status='read', id='wamid.HBgM...')
    Hook->>DB: UPDATE whatsapp_logs SET status='read' WHERE wamid='wamid.HBgM...'
    Hook-->>Meta: HTTP 200 EVENT_RECEIVED
```

---

## 2. Meta Configuration Details

Hamare platform ke tamam Meta credentials aur endpoints:

| Property | Value / Description |
| :--- | :--- |
| **Meta App ID** | `939292512277837` (*Shalimar Co*) |
| **App Secret** | `0fa456f364475f6bb7de3bf94f9a8f2a` |
| **WABA ID** | `951053904498648` |
| **Phone Number ID** | `1143501022169125` (*+92 323 0203384*) |
| **Webhook Callback URL** | `https://shalimarproperties.com/public/webhooks/whatsapp` |
| **Webhook Verify Token** | `c120790ddb575b176661eb7ec1ccb2a7ba9ee2d4fd1908c2914182410686413f` |
| **Subscribed Field** | `messages` |
| **Meta Subscription Status** | **Active (`"active": true`)** |

---

## 3. Webhook Controller Kese Kaam Karta Hai?

Controller File: `app/Controllers/WhatsappWebhook.php`

### A. Verification Handshake (`GET /webhooks/whatsapp`)
Jab bhi Meta pe webhook configure hota hai ya Meta check karta hai, Meta hamare server par ek `GET` request bhejta hai:
```text
GET /webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=c120790...&hub.challenge=1158201244
```
1. Controller check karta hai ke `hub.mode === 'subscribe'` aur token match ho raha hai ya nahi.
2. Token match hone par Controller **HTTP 200** aur wahi **challenge string** return karta hai.
3. Meta fauran webhook ko green/active kar deta hai. Agar token ghalat ho to **HTTP 403 Forbidden** milti hai.

### B. Event Notification (`POST /webhooks/whatsapp`)
Jab bhi user ke phone par event hota hai, Meta Controller par JSON POST request bhejta hai:

#### 1. Status Events (Delivered / Read / Failed)
Meta ka payload:
```json
{
  "object": "whatsapp_business_account",
  "entry": [{
    "id": "951053904498648",
    "changes": [{
      "value": {
        "messaging_product": "whatsapp",
        "statuses": [{
          "id": "wamid.HBgMOTIzMTM3Njg0NDc4FQIAERgS...",
          "status": "delivered",
          "timestamp": "1731600000",
          "recipient_id": "923137684478"
        }]
      },
      "field": "messages"
    }]
  }]
}
```
* **Process:** Controller `wamid` match karta hai jo table me pehle se save thi.
* **Database Action:**
  ```sql
  UPDATE whatsapp_logs 
  SET status = 'delivered', 
      responce = '<full_raw_webhook_json>', 
      response = '<full_raw_webhook_json>', 
      updated_at = NOW() 
  WHERE wamid = 'wamid.HBgMOTIzMTM3Njg0NDc4FQIAERgS...';
  ```
* Is tarah table me status `200` se update ho kar automatically **`delivered`** ya **`read`** ho jata hai!

#### 2. Inbound Messages (Agar client WhatsApp pe reply kare)
Agar koi client hamare number par message bhejta hai:
* Controller use `type = 'inbound_message'`, message text, aur sender mobile number ke sath `whatsapp_logs` table me insert karta hai.

---

## 4. Database Table Schema (`whatsapp_logs`)

Database: `propertys_db`  
Table: `whatsapp_logs`

| Column | Type | Description |
| :--- | :--- | :--- |
| `id` | BIGINT AUTO_INCREMENT | Unique Record ID |
| `mobile` | VARCHAR(30) | Customer ka WhatsApp number (e.g. `923137684478`) |
| `otp` | VARCHAR(20) | Generated OTP code (e.g. `936426`) |
| `wamid` | VARCHAR(255) | Meta Unique Message ID (`wamid.HBgM...`) — Linking Key |
| `type` | VARCHAR(50) | `customer_login`, `webhook_status`, `inbound_message` |
| `template_name` | VARCHAR(100) | Meta approved template (e.g. `temp`) |
| `message` | TEXT | OTP message ka full content / status title |
| `payload` | LONGTEXT | Meta API ko bheja gaya JSON request payload |
| `responce` | LONGTEXT | Meta se aaya raw response / Webhook raw event JSON |
| `response` | LONGTEXT | Duplicate alias (queries ki sahoolat ke liye) |
| `status` | VARCHAR(50) | `200` (initially accepted) -> `delivered` -> `read` ya `failed` |
| `created_at` | DATETIME | Message send hone ka waqt |
| `updated_at` | DATETIME | Status update hone ka waqt |

---

## 5. Status Flow Table

| Status | Stage | Meaning |
| :--- | :--- | :--- |
| **`200`** | Initial API Response | Message Meta server ne accept kar liya hai aur dispatch ho chuka hai. |
| **`sent`** | Webhook Event | Meta ke server se message nikal kar carrier/telecom network par chala gaya (Single Tick ✓). |
| **`delivered`** | Webhook Event | User ke phone ne message receive kar liya (Double Grey Tick ✓✓). |
| **`read`** | Webhook Event | User ne WhatsApp khol kar message read kar liya (Blue Tick ✓✓). |
| **`failed`** | Failure | Message deliver nahi ho saka (e.g. invalid WhatsApp number, user block, rate limit). |

---

## 6. Testing & Maintenance Commands

### A. Webhook Live Test Check Karna
Terminal se yeh command chala kar check karein ke server handshake theek de raha hai:
```bash
curl -i -k "https://shalimarproperties.com/public/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=c120790ddb575b176661eb7ec1ccb2a7ba9ee2d4fd1908c2914182410686413f&hub.challenge=test_ok"
```
*(Response: `HTTP/2 200` aur body: `test_ok` aani chahiye).*

### B. Meta Subscription Status Check Karna
```bash
curl -s "https://graph.facebook.com/v23.0/939292512277837/subscriptions?access_token=939292512277837|0fa456f364475f6bb7de3bf94f9a8f2a"
```
*(Meta response me `active: true` aana chahiye).*

### C. Live Database Logs Check Karna (Server Par)
```bash
mysql -u propertys_user -p'propertys@1122' propertys_db -e "SELECT id, mobile, wamid, type, status, updated_at FROM whatsapp_logs ORDER BY id DESC LIMIT 10;"
```

---

## 7. File Backups
Kisi bhi change se pehle banaye gaye original files ke backups server par mehfooz hain:
- `/home/propertys_user11/backups/2026-11-15-abdullah/app/Services/`
- `/home/propertys_user11/backups/15-11-2026-abdullah/app/Services/`
- `/home/propertys_user11/www/app/Services/MetaWhatsappOtp.php.bak-2026-11-15-abdullah`
- `/home/propertys_user11/www/app/Services/JazzCustomerSms.php.bak-2026-11-15-abdullah`
