# Telephony (operators)

Everything that talks to a telephone operator lives here, so the rest of the app never depends on one operator.

| File | What it does |
|---|---|
| `Contracts/Operator.php` | The rules every operator class must follow: read its webhooks, and (later) start a masked outgoing call. |
| `CallEvent.php` | One call update in our own words (dial, attended, post, missed). |
| `Operators/VodafoneIdea.php` | Vodafone Idea "VCCS PingBack API": reads GET/POST, form, JSON or XML webhooks. |
| `OperatorRegistry.php` | Finds the operator class from its key (`vi`). |

## How a call reaches the app

1. The operator calls `https://crm.softnite.in/hooks/{operator}/{token}/{event}`.
   `{token}` is the Admin's secret webhook token (Admin → Settings shows the full URLs).
2. `App\Http\Controllers\Webhooks\OperatorWebhookController` checks the sender IP (`VI_ALLOWED_IPS` in `.env`),
   opens that Admin's database and asks the operator class to `parse()` the request.
3. `App\Services\Calls\CallRecorder` saves it in `call_logs`, links the lead and agent, and for a missed call
   creates a call-back task.

## Adding another operator

1. Create `Operators/YourOperator.php` implementing `Contracts/Operator`.
2. Add it to `config/crm.php` → `operators` with a short key, e.g. `'exotel' => App\Telephony\Operators\Exotel::class`.
3. Give the operator the webhook URLs with that key. Nothing else changes.

## Outgoing calls (Call Now)

`canDialOut()` is `false` for Vodafone Idea until VI gives the click-to-call API. While it is false, the agent's
**Call Now** button is shown disabled with a note. When the API arrives, fill in `dialOut()` and return `true`.
