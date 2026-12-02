# SuperStore

A smart-store simulation where sensors, scanners and single-board computers connect the customer experience to store management.

Final project for **Internet of Things (420-521-VA)**, Vanier College.

---

## Overview

SuperStore is built in three phases, each adding to the last.

| Phase | Scope | Status |
|---|---|---|
| **1. Customer registration** | Sign-up and login | Done |
| **2. IoT dashboard** | Fridge sensors over MQTT, thresholds, email alerts, fan control | Done |
| **3. Store operations** | Product management, inventory, barcode/RFID scanning, self-checkout, loyalty points | In progress |

The application has two sides:

- **Management** (admins): fridge monitoring, products and inventory.
- **Customers**: account, self-checkout station, points and receipts.

## Features

**Phase 1: Registration**
- Sign-up and login with server-side validation and hashed passwords

**Phase 2: Fridge monitoring**
- Two ESP32 + DHT11 sensors publish temperature and humidity over MQTT (`Frig1`, `Frig2`)
- Existing fridge dashboard keeps its live gauges, fan controls and per-fridge temperature thresholds
- BLE sensor page (`/ble`): live temperature, humidity, light, motion and battery from the Minew MSP01, history charts (1 h / 24 h / 7 days), latest readings and CSV export
- Global fan status and control; the website emails the ESP32 temperature alerts through Brevo
- Per-fridge temperature thresholds stored in the database
- Email alert when a fridge is too warm; replying **YES** turns the fan (DC motor) on

**Phase 3: Store operations**
- Product types identified by their barcode (UPC), with a category from a fixed list and a producer: "KitKat 4 Finger 45g" by Nestle
- Every physical item has its own RFID tag (EPC). Receiving stock = scan the type's barcode, put all the new items on the reader
- Stock = tagged items not sold yet; low-stock flags with a limit set for each category on the Products page
- Customer accounts: profile editing, password change and "Forgot your password?" by email; admins see every customer, edit accounts and can email a password reset link
- Self-checkout (RFID only): put everything on the reader, all items appear at once, grouped by type ("KitKat × 5"); membership card, payment simulation, points, emailed receipt with a thank-you message (sent through Brevo right after payment)

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8, MVC (no framework) |
| Database | PostgreSQL on Supabase, through its REST API |
| Frontend | HTML, CSS, JavaScript |
| Hardware control | Python 3 (`gpiozero`, `paho-mqtt`, `pyserial`) on Raspberry Pi 5 |
| Messaging | MQTT (Mosquitto) |
| Microcontrollers | ESP32 + DHT11 (Arduino C++) |
| Scanners | USB barcode scanner, Chafon CF600 UHF RFID reader |

## Architecture

```
ESP32 + DHT11 ──MQTT──▶ Mosquitto ──▶ monitor.py ◀──HTTP───▶ ┐
MSP01 sensor ──BLE──▶ Pareto Anywhere ──▶ ble.py ──HTTP────▶ │
RFID reader ──────────▶ RFID_Scanner.py ───HTTP────────────▶ │ PHP app (Pi) ──REST──▶ Supabase
Barcode scanner ──▶ browser (types like a keyboard) ───────▶ ┘
                         monitor.py ──GPIO──▶ motor driver ──▶ DC motor
```

Devices never talk to the database directly: every device and page goes through the PHP API, and only the models talk to Supabase.

**Request flow:** `public/index.php` matches the route and calls a controller → the controller validates the input and calls a model → the model queries Supabase → the controller renders a view or returns JSON.

## Project Structure

```
SuperStore/
├── app/
│   ├── controllers/   # Auth, Threshold, ReadingApi, FanApi, Product, ScanApi
│   ├── models/        # Customer, Fridge, Reading, FanState, Alert, Product, Reception, Scan
│   ├── services/      # SupaClient (Supabase requests)
│   └── views/         # login, signup, dashboard, thresholds
├── config/
│   ├── db.php         # loads .env, Supabase REST helper
│   └── db.sql         # database schema, one section per phase
├── docs/              # database design, ER diagram, API reference
├── public/            # index.php (routes) and assets
└── scripts/           # Raspberry Pi and ESP32 programs
```

## Getting Started

### 1. Configuration

Copy `.env.example` to `.env` and fill in:

| Key | Description |
|---|---|
| `SUPABASE_URL` | Supabase → Project Settings → API |
| `SUPABASE_SECRET_KEY` | Secret key (server only, never commit it) |
| `BREVO_API_KEY` | Brevo → SMTP & API → API keys (free plan: 300 emails a day). Sends every email: receipts, password resets and fridge alerts |
| `MAIL_FROM_EMAIL`, `MAIL_FROM_NAME` | The sender: an address verified in Brevo (Senders, domains & IPs), and the name shown, e.g. `SuperStore` |
| `APP_URL` | Address customers open the site at, used in email links, e.g. `http://192.168.1.50:8000` |
| `GMAIL_USER`, `GMAIL_APP_PASSWORD` | Gmail inbox the fridge alert replies go to; `monitor.py` reads it and turns the fan on for a YES reply |
| `ALERT_TO` | Address that receives fridge alerts and replies YES (defaults to `GMAIL_USER`) |

### 2. Database

For a fresh database, run `config/db.sql` in the Supabase SQL Editor. Then apply `config/checkout.sql`, `config/receipt_emails.sql`, `config/reports.sql`, `config/ble.sql`, `config/password_resets.sql`, `config/customer_activity.sql` and `config/category_low_stock.sql`, in that order. All seven are safe to run again on an existing database. Give your account admin access:

```sql
UPDATE customers SET is_admin = TRUE WHERE email = 'you@example.com';
```

### 3. Raspberry Pi

```bash
sudo apt install php-cli php-curl mosquitto python3-gpiozero python3-paho-mqtt python3-dotenv python3-serial
php -S 0.0.0.0:8000 -t public
```

For the demo, one command starts everything (Mosquitto, the website, `monitor.py`, the RFID reader, Pareto Anywhere with its Bluetooth forwarder, and `ble.py`), each with its own log in `logs/`. Ctrl+C stops them all and switches the fan off:

```bash
bash scripts/start-demo.sh
```

Or start them one by one, in separate terminals:

```bash
python3 scripts/monitor.py                          # fridge readings, YES replies and the fan motor
python3 scripts/RFID_Scanner.py --port /dev/ttyUSB0 # RFID reader (docs/RFID.md)
python3 scripts/ble.py                              # MSP01 sensor through Pareto Anywhere (BLE_SENSOR_MAC in .env)
```

The ESP32 boards must reach the broker from the network. Check first: `grep -rn "listener\|allow_anonymous" /etc/mosquitto/`. Only if nothing is printed, add these two lines to `/etc/mosquitto/conf.d/superstore.conf` and run `sudo systemctl restart mosquitto` (the same `listener 1883` in two files stops Mosquitto from starting):

```
listener 1883
allow_anonymous true
```

If Pareto Anywhere and barnowl-hci already run as system services on the Pi, `start-demo.sh` uses them and does not start a second copy. For the MSP01 to be heard all the time, its HT (and light) slot must advertise periodically: in BeaconSET Plus, Base Params on and Trigger Params off on those slots.

### 4. ESP32 boards

Open `scripts/esp32_sensor/esp32_sensor.ino` in the Arduino IDE, install **PubSubClient** and **DHT sensor library**, set the Wi-Fi credentials and the Pi's IP address, and flash one board with `TOPIC = "Frig1"` and the other with `"Frig2"`.

### 5. RFID reader

Set the reader to **CDC_COM** once and do the one-time Pi driver setup (see [CF600 reader setup](docs/RFID.md)), plug it into the Pi, then in another terminal:

```bash
python3 scripts/RFID_Scanner.py --port /dev/ttyUSB0
```

### 6. Checkout demo and receipt email

See the [demonstration guide](docs/Demonstration.md) for the delivery, scan, payment, and receipt workflow. With the Brevo settings in `.env`, members get their receipt by email as soon as they pay; nothing else needs to run.

## API

| Area | Routes |
|---|---|
| Accounts | `POST /register`, `POST /login`, `GET /logout`, `GET/POST /forgot-password`, `GET/POST /reset-password` |
| My account | `GET /account`, `POST /account/profile`, `/account/password`, `/account/membership`, `GET /account/orders/export`, `/account/prices/export` |
| Customers (admin) | `GET /customers`, `/customers/export`, `/customers/edit`, `POST /customers/update`, `/customers/reset-password` |
| Dashboard | `GET /dashboard`, `GET/POST /thresholds`, `GET /api/thresholds` |
| Sensors and fan | `POST /api/readings`, `GET /api/readings/latest`, `GET/POST /api/fan` |
| Products (admin) | `GET /products`, `/products/create`, `/products/edit`, `/products/show`, `/products/receive` |
| Product actions (admin) | `POST /products`, `/products/update`, `/products/delete`, `/receptions` |
| Scanners | `GET /api/products/lookup?code=` (barcode), `GET /api/items/lookup?epcs=` (RFID tags), `POST /api/scans`, `GET /api/scans/latest` |
| BLE sensor | `GET /ble`, `GET /ble/export`, `POST /api/ble-readings`, `GET /api/ble-readings/latest`, `/api/ble-readings/history`, `/api/ble-readings/sensors` |

Request and response formats: [`docs/API.md`](docs/API.md).

## Database

Design, relationships and examples: [`docs/ER.md`](docs/ER.md). Editable diagram: [`docs/SuperStore-ERD.drawio`](docs/SuperStore-ERD.drawio).

![ER diagram](docs/SuperStore-ERD.png)

## Hardware

| Component | Phase | Connection |
|---|---|---|
| 2 × ESP32 + DHT11 | 2 | Wi-Fi (MQTT) |
| DC motor + driver | 2 | GPIO 22 (enable), 27 (in 1), 17 (in 2) |
| USB barcode scanner | 3 | USB (keyboard mode) |
| Chafon CF600 RFID reader | 3 | USB (virtual COM port, `/dev/ttyUSB0` on the Pi) |

All pins use BCM numbering on a Raspberry Pi 5.

## Team

Group of four, each with a Raspberry Pi 5. Phase 3 is split between management (inventory backend, database, inventory pages) and self-checkout.
