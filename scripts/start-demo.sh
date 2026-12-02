#!/usr/bin/env bash
# Starts everything the demo needs on the Raspberry Pi, with one command:
#
#     bash scripts/start-demo.sh
#
# Each program runs in the background and writes to its own file in logs/
# (logs/website.log, logs/monitor.log, ...). Press Ctrl+C to stop them all;
# monitor.py switches the fan off as it stops.
#
# Defaults, which you can change for one run, e.g. RFID_PORT=/dev/ttyUSB1 bash scripts/start-demo.sh
#     RFID_PORT=/dev/ttyUSB0             the RFID reader (ls /dev/ttyUSB* lists the ports, setup in docs/RFID.md)
#     PARETO_DIR=~/pareto-anywhere       where Pareto Anywhere is installed
#     BARNOWL_DIR=~/barnowl-hci          where barnowl-hci is installed
set -u
set -m                     # each program gets its own process group, so Ctrl+C only reaches this script
# With set -m, a command run in the foreground (sleep, curl...) takes the terminal and gets
# Ctrl+C instead of this script, so the trap would never run. That is why waits below are
# written "sleep N & wait $!": the script itself waits, and Ctrl+C reaches stop_all at once.
cd "$(dirname "$0")/.."    # the project folder, wherever the script is started from

RFID_PORT="${RFID_PORT:-/dev/ttyUSB0}"
PARETO_DIR="${PARETO_DIR:-$HOME/pareto-anywhere}"
BARNOWL_DIR="${BARNOWL_DIR:-$HOME/barnowl-hci}"

names=()    # name of each program started, in the same order as pids
pids=()
mkdir -p logs

# start NAME COMMAND...: runs the command in the background, its output in logs/NAME.log.
start() {
    local name=$1
    shift
    "$@" < /dev/null > "logs/$name.log" 2>&1 &    # no keyboard input: a background program must never wait on the terminal
    names+=("$name")
    pids+=($!)
    echo "  started  $name   (logs/$name.log)"
}

skip() {
    echo "  skipped  $1   ($2)"
}

# Ctrl+C: send each program the same Ctrl+C (SIGINT), so monitor.py switches the fan off and
# the RFID script stops the reader, like when they are stopped in their own terminal.
stop_all() {
    trap - INT TERM
    set +m                                    # no "[1] Interrupt ..." job messages while stopping
    echo
    echo "Stopping everything..."
    # set -m gave each program its own process group (id = its pid): signal the whole group,
    # so helpers a program started (PHP workers, Node child processes) stop with it.
    for pid in "${pids[@]}"; do kill -INT -- "-$pid" 2> /dev/null; done
    for _ in $(seq 1 10); do                  # give them up to 5 seconds to finish
        kill -0 "${pids[@]}" 2> /dev/null || break
        sleep 0.5
    done
    for pid in "${pids[@]}"; do kill -- "-$pid" 2> /dev/null; done   # anything still running is stopped now
    wait 2> /dev/null
    echo "Everything is stopped."
    exit 0
}
trap stop_all INT TERM

if [ ! -f .env ]; then
    echo "There is no .env file in $(pwd). Copy .env.example to .env and fill it in first."
    exit 1
fi

echo "Starting the SuperStore demo..."

# 0. Stop whatever an earlier start left running (only this user's copies), so nothing runs twice.
#    Ctrl+C (SIGINT) first, like stop_all, so monitor.py switches the fan off; then force what is left.
earlier=('php -S 0.0.0.0:8000' 'scripts/monitor.py' 'scripts/RFID_Scanner.py' 'scripts/ble.py'
         'bin/pareto-anywhere' 'bin/barnowl-hci-forwarder')
found=0
for pattern in "${earlier[@]}"; do
    if pgrep -u "$(id -un)" -f "$pattern" > /dev/null; then
        pkill -INT -u "$(id -un)" -f "$pattern"
        echo "  stopped  $pattern   (left over from an earlier start)"
        found=1
    fi
done
if [ "$found" = 1 ]; then
    for _ in $(seq 1 10); do                  # up to 5 seconds
        still=0
        for pattern in "${earlier[@]}"; do pgrep -u "$(id -un)" -f "$pattern" > /dev/null && still=1; done
        [ "$still" = 0 ] && break
        sleep 0.5
    done
    for pattern in "${earlier[@]}"; do pkill -u "$(id -un)" -f "$pattern"; done
    sleep 0.5
fi

# 1. Mosquitto (MQTT broker for the ESP32 boards). It is a system service, so it keeps running after Ctrl+C.
if systemctl is-active --quiet mosquitto || sudo systemctl start mosquitto; then
    echo "  running  mosquitto   (system service)"
else
    echo "  FAILED   mosquitto   (sudo systemctl status mosquitto shows why)"
fi

# 2. The website. The scripts below send their data to it, so wait until it answers.
if ss -ltn | grep -q ':8000 '; then    # still used after step 0: another program or user has it
    echo "  Port 8000 is used by another program:  sudo ss -ltnp | grep ':8000 '  shows which."
    stop_all
fi
start website env PHP_CLI_SERVER_WORKERS=4 php -S 0.0.0.0:8000 -t public   # 4 workers: every API call waits on Supabase
for _ in $(seq 1 20); do
    curl -s -o /dev/null http://localhost:8000/login && break
    sleep 0.5 & wait $!
done

# 3. Fridges, alert replies and the fan. -u: print each line to the log right away.
start monitor python3 -u scripts/monitor.py

# 4. RFID reader for the self-checkout and Receive stock pages.
if [ -e "$RFID_PORT" ]; then
    start rfid python3 -u scripts/RFID_Scanner.py --port "$RFID_PORT"
else
    skip rfid "no reader at $RFID_PORT: plug it in, or set RFID_PORT"
fi

# 5. BLE sensor: Pareto Anywhere, the Bluetooth forwarder that feeds it, then ble.py.
#    They run from the user's own ~/pareto-anywhere and ~/barnowl-hci (no reelyactive user or
#    systemd service needed). If a copy is already running, a second one would only fight it,
#    so each is started only when it is not running yet.
if [ -d "$PARETO_DIR" ] && [ -d "$BARNOWL_DIR" ]; then
    if ss -ltn | grep -q ':3001 '; then
        echo "  running  pareto   (already running: not started again)"
    else
        start pareto env -C "$PARETO_DIR" node bin/pareto-anywhere
    fi
    if pgrep -f barnowl-hci-forwarder > /dev/null; then
        echo "  running  forwarder   (already running: not started again)"
    else
        start forwarder env -C "$BARNOWL_DIR" node bin/barnowl-hci-forwarder
    fi
    start ble python3 -u scripts/ble.py
else
    skip ble "Pareto Anywhere or barnowl-hci is not installed in $PARETO_DIR / $BARNOWL_DIR"
fi

ip=$(hostname -I 2> /dev/null | awk '{print $1}')
echo
echo "Website: http://${ip:-localhost}:8000    (the email links use APP_URL in .env)"
echo "Watch a program with: tail -f logs/monitor.log"
echo "Press Ctrl+C to stop everything."
echo

# Report any program that stops on its own, once, with the end of its log.
stopped=()
while true; do
    sleep 5 & wait $!
    for i in "${!pids[@]}"; do
        if [ -z "${stopped[$i]:-}" ] && ! kill -0 "${pids[$i]}" 2> /dev/null; then
            stopped[$i]=1
            echo "!! ${names[$i]} stopped. Last lines of logs/${names[$i]}.log:"
            tail -n 5 "logs/${names[$i]}.log" | sed 's/^/     /'
        fi
    done
done
