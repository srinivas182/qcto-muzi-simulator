#!/usr/bin/env python3
"""API speed check (Sprint 7.5): p50 and p95 of the standard reads, against the 150 ms budget.

Run it from anywhere in South Africa against a demo server, with the private demo password:

    python3 deploy/speed-check.py --host ubuntu.muzhi.co.za --password "$(grep -m1 '^DEMO_PASSWORD=' .env.production | cut -d= -f2-)"

Locally (API on port 8000):  python3 deploy/speed-check.py --base http://127.0.0.1:8000 --host ubuntu.simuwork.test
It only reads; it changes nothing. Sign-ins are limited per minute, so it signs in twice and reuses the tokens.
"""
import argparse
import json
import statistics
import time
import urllib.request

BUDGET_MS = 150


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('--host', required=True, help='the demo provider, for example ubuntu.muzhi.co.za')
    ap.add_argument('--base', help='where to connect, if not https://<host>')
    ap.add_argument('--password', default='demo-password-2026')
    ap.add_argument('--requests', type=int, default=200)
    a = ap.parse_args()
    base = (a.base or f'https://{a.host}').rstrip('/') + '/api/v1'

    def call(path: str, data: dict | None = None, token: str | None = None) -> tuple[float, dict]:
        headers = {'Host': a.host, 'Accept': 'application/json'}
        if token:
            headers['Authorization'] = 'Bearer ' + token
        if data is not None:
            headers['Content-Type'] = 'application/json'
        req = urllib.request.Request(base + path, data=json.dumps(data).encode() if data is not None else None, headers=headers)
        start = time.perf_counter()
        body = urllib.request.urlopen(req, timeout=30).read()
        return (time.perf_counter() - start) * 1000, json.loads(body)

    def sign_in(email: str) -> str:
        _, d = call('/auth/login', {'email': email, 'password': a.password})
        return d.get('token') or d['data']['token']

    learner, admin = sign_in('learner@ubuntu.demo'), sign_in('admin@ubuntu.demo')
    _, home = call('/learn/home', token=learner)
    eid = (home.get('data') or home)['enrolments'][0]['id']
    reads = [
        ('provider (public)', '/tenant', None),
        ('learner home', '/learn/home', learner),
        ('learner programme', f'/learn/enrolments/{eid}/activities', learner),
        ('learner assessments', f'/learn/enrolments/{eid}/assessments', learner),
        ('admin learner list', '/learners', admin),
    ]
    over = False
    for name, path, token in reads:
        for _ in range(10):  # warm up
            call(path, token=token)
        times = sorted(call(path, token=token)[0] for _ in range(a.requests))
        p95 = times[max(0, int(len(times) * 0.95) - 1)]
        over = over or p95 >= BUDGET_MS
        print(f'{name:22s} p50 {statistics.median(times):6.1f} ms   p95 {p95:6.1f} ms   {"OVER BUDGET" if p95 >= BUDGET_MS else "ok"}')
    print(f'Budget: p95 under {BUDGET_MS} ms. Times include the network from here to the server.')
    return 1 if over else 0


if __name__ == '__main__':
    raise SystemExit(main())
