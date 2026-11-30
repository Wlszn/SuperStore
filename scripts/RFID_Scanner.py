"""Chafon CF600 RFID reader -> SuperStore. Setup and usage: docs/RFID.md.

    python3 scripts/RFID_Scanner.py                           (Raspberry Pi: finds the reader)
    python scripts/RFID_Scanner.py --port COM6                (Windows)

The Pi may see the reader as a serial port (/dev/ttyACM0) or as a USB HID device
(/dev/hidrawN): both carry the same CF600 frames, and both work. Every tag it reads is
sent to POST /api/scans, where the self-checkout and Receive stock pages pick it up.
"""
import argparse
import glob
import json
import os
import sys
import time
import urllib.request

import serial

PORT = "auto"  # /dev/ttyACM0 if it exists, otherwise the reader's HID device; COM6 or similar on Windows
BAUD = 115200  # CF600 serial baud rate
HID_ID = "0483:5750"  # USB vendor:product of the CF600 (lsusb)

# Chafon CF600 commands (frame: CF | addr FF | command | length | data | CRC-16, high byte first).
# Start reading: command 0x0001 with count 0 and parameter 0 = keep reading until told to stop.
START_READING = bytes([0xCF, 0xFF, 0x00, 0x01, 0x05, 0x00, 0x00, 0x00, 0x00, 0x00, 0xF5, 0xB5])
STOP_READING = bytes([0xCF, 0xFF, 0x00, 0x02, 0x00, 0xE7, 0x61])
RESTART_AFTER = 5  # seconds without any data before the start command is sent again


def parse_epcs(buf):
    """
    Pull EPCs out of CF600 tag frames.

    Frame:
    CF | addr | cmd(2) | len | status | rssi(2) |
    ant | ? | epc_len | epc | crc(2)

    Returns:
        (list of EPC hex strings, leftover bytes)
    """
    epcs = []
    i = 0

    while True:
        i = buf.find(0xCF, i)

        if i < 0 or i + 5 > len(buf):
            return epcs, buf[i:] if i >= 0 else b""

        length = buf[i + 4]
        end = i + 5 + length + 2

        if end > len(buf):
            return epcs, buf[i:]

        data = buf[i + 5:i + 5 + length]

        # Only tag frames (command 00 01, status 00); other replies, like the start command's, are skipped.
        if buf[i + 2:i + 4] == b"\x00\x01" and length >= 6 and data[0] == 0x00:
            epc_len = data[5]
            epc = data[6:6 + epc_len]

            if 1 <= epc_len <= 12 and len(epc) == epc_len:
                epcs.append(epc.hex().upper())

        i = end


class SerialReader(serial.Serial):
    """The reader as a serial port (CDC_COM): /dev/ttyACM0 on the Pi, COM6 on Windows."""

    def read_available(self):
        return self.read(self.in_waiting)


class HidReader:
    """The reader as a USB HID device (/dev/hidrawN on Linux): no driver or SDK needed.
    Each 64-byte report carries one CF600 frame, padded with zeros."""

    REPORT_SIZE = 64

    def __init__(self, path):
        self.fd = os.open(path, os.O_RDWR | os.O_NONBLOCK)

    def write(self, frame):
        # The first byte is the report number: 0, because the reader does not number its reports.
        os.write(self.fd, b"\x00" + frame.ljust(self.REPORT_SIZE, b"\x00"))

    def read_available(self):
        data = b""
        while True:
            try:
                report = os.read(self.fd, self.REPORT_SIZE)
            except BlockingIOError:  # nothing more waiting
                return data
            if not report:
                return data
            data += report

    def reset_input_buffer(self):
        self.read_available()

    def __enter__(self):
        return self

    def __exit__(self, *error):
        os.close(self.fd)


def find_hid_reader():
    """/dev/hidrawN of the CF600's data interface (USB interface 0; interface 1 is a keyboard), or None."""
    for path in sorted(glob.glob("/sys/class/hidraw/hidraw*")):
        device = os.path.realpath(os.path.join(path, "device"))
        if HID_ID in device and device.split("/")[-2].endswith(":1.0"):
            return "/dev/" + os.path.basename(path)
    return None


def open_reader(port):
    """Opens the reader on PORT; "auto" tries /dev/ttyACM0, then the HID device."""
    if port == "auto":
        port = "/dev/ttyACM0" if os.path.exists("/dev/ttyACM0") else find_hid_reader()
        if port is None:
            raise OSError("no CF600 found. Plug it in, or pass --port (COM6 or similar on Windows)")
    print(f"Using the reader on {port}.", flush=True)
    if "hidraw" in port:
        return HidReader(port)
    return SerialReader(port, BAUD, timeout=0.5)


def publish(url, tags):
    """Sends one batch of EPCs to SuperStore."""
    request = urllib.request.Request(
        url.rstrip("/") + "/api/scans",
        data=json.dumps({"epcs": tags}).encode(),
        headers={"Content-Type": "application/json"}, method="POST",
    )
    with urllib.request.urlopen(request, timeout=10) as response:
        result = json.load(response)
        if result.get("status") != "success":
            raise RuntimeError("SuperStore rejected the scan batch.")


def main():
    parser = argparse.ArgumentParser(description="CF600 serial bridge for SuperStore")
    parser.add_argument("--port", default=PORT, help="auto (default), /dev/ttyACM0, /dev/hidraw3 or COM6")
    parser.add_argument("--url", default="http://127.0.0.1:8000", help="SuperStore base URL")
    args = parser.parse_args()

    with open_reader(args.port) as reader:
        print(f"Reader connected. Sending scans to {args.url}.", flush=True)
        # The reader waits for commands (answer mode): start it once and it streams one frame per tag read.
        reader.reset_input_buffer()
        reader.write(START_READING)
        last_data = time.monotonic()
        buffer = b""
        try:
            while True:
                time.sleep(0.5)
                received = reader.read_available()
                if received:
                    last_data = time.monotonic()
                elif time.monotonic() - last_data > RESTART_AFTER:
                    reader.write(START_READING)  # in case the reader stopped reading (for example after a reset)
                    last_data = time.monotonic()
                buffer += received
                epcs, buffer = parse_epcs(buffer)
                tags = list(dict.fromkeys(epcs))
                for offset in range(0, len(tags), 100):
                    batch = tags[offset:offset + 100]
                    try:
                        publish(args.url, batch)
                        print(f"Sent {len(batch)} tag(s) to SuperStore.", flush=True)
                    except (OSError, ValueError, RuntimeError) as error:
                        print(f"Could not send scans to {args.url}: {error}", file=sys.stderr, flush=True)
                        time.sleep(1)
        finally:
            reader.write(STOP_READING)  # leave the reader idle when the script stops


if __name__ == "__main__":
    try:
        main()
    except KeyboardInterrupt:
        print("Reader stopped.")
    except PermissionError as error:
        print(f"Could not open the RFID reader: {error}. See docs/RFID.md: the udev rule "
              "(HID) or the dialout group (serial) gives your user access.", file=sys.stderr)
        sys.exit(1)
    except OSError as error:
        print(f"Could not open or read the RFID reader: {error}", file=sys.stderr)
        sys.exit(1)