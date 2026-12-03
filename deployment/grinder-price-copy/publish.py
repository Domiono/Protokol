"""Publish only the grinder's public wording, preserving price and inventory data."""
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import sys
import time
import urllib.request
import uuid

import paramiko

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'offer-editor'))
from preflight import PINS

URL = 'https://rentmor.pl/'
OFFER = 'szlifierka-do-betonu-i-posadzek-250mm-wynajem-krakow/'
NAME = 'Szlifierka do betonu i posadzek 250mm - Wynajem Kraków'


def public(path):
    req = urllib.request.Request(URL + path + '?copy_check=' + uuid.uuid4().hex,
                                 headers={'Cache-Control': 'no-cache'})
    with urllib.request.urlopen(req, timeout=16) as response:
        return response.read(2_000_001).decode()


def prices():
    data = json.loads(public('mortii_api.php'))
    p, = [item for item in data['products'] if item['name'] == NAME]
    return p


def check_page():
    h = public(OFFER)
    expected = [
        'Aktualne stawki dodatków znajdziesz w sekcji',
        'Odkurzacz możesz zaznaczyć w formularzu rezerwacji.',
        '50 zł za każde rozpoczęte 0,5 mm zużycia tarczy do betonu.',
        'data-rm-booking-options',
        'mortii.js',
    ]
    stale = ['odkurzacz +40 zł/doba', 'za dodatkowe 40 zł za dobę', '190 zł/doba',
             'z odkurzaczem + 40 zł doba', 'elastycznego - 150 zł doba']
    if not all(s in h for s in expected) or any(s in h for s in stale):
        raise RuntimeError('Public offer copy verification failed')


def call(transport, mode, token, sha=''):
    source = (HERE / 'copy.php').read_text() + (HERE / 'remote.php').read_text().split('declare(strict_types=1);', 1)[1]
    source = source.replace('__MODE__', mode).replace('__TOKEN__', token).replace('__EXPECTED__', sha)
    c = transport.open_session(timeout=25)
    c.settimeout(45)
    try:
        c.exec_command('php -d display_errors=0 -d log_errors=0')
        c.sendall(source.encode())
        c.shutdown_write()
        out = b''
        while part := c.recv(4096):
            out += part
            if len(out) > 4000:
                raise RuntimeError('Invalid remote receipt')
        lines = [line for line in out.decode().splitlines() if line.startswith('COPY_')]
        if c.recv_exit_status() or len(lines) != 1:
            raise RuntimeError(lines[-1] if lines else 'Remote operation refused')
        return lines[0]
    finally:
        c.close()


def fresh(mode, token, sha=''):
    print("Starting hosting step:", mode, flush=True)
    transport = paramiko.Transport((os.environ['FTP_SERVER'], 22222))
    try:
        transport.start_client(timeout=25)
        key = transport.get_remote_server_key().asbytes()
        pin = base64.b64encode(hashlib.sha256(key).digest()).decode().rstrip('=')
        if pin not in PINS:
            raise RuntimeError('Hosting key pin mismatch')
        transport.auth_password(os.environ['FTP_USERNAME'], os.environ['FTP_PASSWORD'], fallback=False)
        result = call(transport, mode, token, sha)
        print("Finished hosting step:", mode, flush=True)
        return result
    finally:
        transport.close()

def main():
    before = prices()
    token = uuid.uuid4().hex
    preview = fresh('preview', token)
    m = re.fullmatch(r'COPY_PREVIEW ([0-9a-f]{64}) ([0-9a-f]{64})', preview)
    if not m:
        raise RuntimeError('Invalid preview receipt')
    old, new = m.groups()
    if old != new and fresh('apply', token, old) != f'COPY_APPLY_OK {new}':
        raise RuntimeError('Missing apply receipt')
    try:
        for attempt in range(3):
            try:
                check_page()
                if prices() != before:
                    raise RuntimeError('Public product data changed')
                break
            except (RuntimeError, OSError):
                if attempt == 2:
                    raise
                time.sleep(2)
    except Exception:
        if old != new:
            print(fresh('rollback', token, new))
        raise
    print('COPY_LIVE_AND_UNCHANGED_FORM_PRICES_VERIFIED')

if __name__ == '__main__':
    try:
        main()
    except Exception as exc:
        print('COPY_STOPPED', type(exc).__name__, str(exc)[:155])
        raise SystemExit(1)
