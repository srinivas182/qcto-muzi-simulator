#!/usr/bin/env python3
"""
P2c: the code runner. Runs a learner's code against a job's checks for C++, Python and JavaScript, each run in a
fresh temporary folder, as its own processes, with CPU, memory, file-size and wall-clock limits.

Two ways in:
  * HTTP (the runner container): POST /run with {"language", "code", "tests"} and the X-Runner-Token header.
  * CLI (the checking engine in CI): python3 run.py < request.json, prints the result.

The result has the workbench's shape: {"results": [{"name", "ok", "got", "expected"}], "logs": [], "error",
"timedOut"}. "got" is the value as JSON, or the error text, exactly as on the learner's device.

Security (see docs/sprints/sprint-p2c-server-runner.md): the container has no network, no secrets and a read-only
root; this script adds per-run limits, so one run can never hold the machine or see another run.
"""
import json
import math
import os
import resource
import shutil
import subprocess
import sys
import tempfile
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

HERE = os.path.dirname(os.path.abspath(__file__))
# In the container the harness sits beside this script; in the repository it is the web's own file.
PY_HARNESS = os.environ.get("SW_PY_HARNESS") or next(
    (p for p in (os.path.join(HERE, "harness.py"), os.path.join(HERE, "..", "web", "src", "sim", "workbench", "harness.py")) if os.path.exists(p)), "harness.py")
MAX_CODE = 20000
MAX_TESTS = 40
CPU_SECONDS = 2
WALL_SECONDS = 4
COMPILE_SECONDS = 20
MEMORY = 512 * 1024 * 1024
OUTPUT = 64 * 1024
SLOTS = threading.BoundedSemaphore(int(os.environ.get("RUNNER_SLOTS", "4")))
MARK = "\x1eSW\x1e"


def limits(cpu, memory):
    def apply():
        resource.setrlimit(resource.RLIMIT_CPU, (cpu, cpu + 1))
        resource.setrlimit(resource.RLIMIT_AS, (memory, memory))
        resource.setrlimit(resource.RLIMIT_FSIZE, (1024 * 1024, 1024 * 1024))
        resource.setrlimit(resource.RLIMIT_NOFILE, (64, 64))
        resource.setrlimit(resource.RLIMIT_CORE, (0, 0))
        os.setsid()
    return apply


def run_proc(args, cwd, stdin=b"", cpu=CPU_SECONDS, wall=WALL_SECONDS, memory=MEMORY):
    """Runs one process with limits. Returns (exit code or None when stopped, stdout, stderr)."""
    env = {"PATH": "/usr/local/bin:/usr/bin:/bin", "HOME": cwd, "LANG": "C.UTF-8"}
    try:
        p = subprocess.run(args, cwd=cwd, input=stdin, capture_output=True, timeout=wall, env=env, preexec_fn=limits(cpu, memory))
        return p.returncode, p.stdout[:OUTPUT].decode("utf-8", "replace"), p.stderr[:OUTPUT].decode("utf-8", "replace")
    except subprocess.TimeoutExpired as e:
        return None, (e.stdout or b"")[:OUTPUT].decode("utf-8", "replace"), ""


def show(v):
    """The workbench's display of a value (JSON; non-finite numbers as JavaScript prints them)."""
    if isinstance(v, float) and not math.isfinite(v):
        return "NaN" if math.isnan(v) else ("Infinity" if v > 0 else "-Infinity")
    return json.dumps(v, separators=(",", ":"), ensure_ascii=False)


def parse(got):
    if got in ("NaN", "Infinity", "-Infinity"):
        return float(got.replace("Infinity", "inf"))
    return json.loads(got)


def same(a, b):
    """The device's comparison: numbers within 1e-9, everything else as JSON."""
    num = lambda x: isinstance(x, (int, float)) and not isinstance(x, bool)
    if num(a) and num(b):
        return abs(a - b) < 1e-9 or (a != a and b != b)
    return show(a) == show(b)


def verdicts(tests, values, error=None, timed_out=False, logs=None):
    results = []
    for t, v in zip(tests, values):
        expected = show(t.get("expect"))
        if v is None:
            results.append({"name": t["name"], "ok": False, "got": "—", "expected": expected})
        elif v[0] == "err":
            timed_out = timed_out or v[1].startswith("TimeoutError")
            results.append({"name": t["name"], "ok": False, "got": v[1], "expected": expected})
        else:
            try:
                value = parse(v[1])
                results.append({"name": t["name"], "ok": same(value, t.get("expect")), "got": show(value), "expected": expected})
            except ValueError:
                results.append({"name": t["name"], "ok": False, "got": v[1], "expected": expected})
    return {"results": results, "logs": (logs or [])[:50], "error": error, "timedOut": timed_out}


# ---------------------------------------------------------------- C++

CPP_HARNESS = r'''
#include <cmath>
#include <cstdio>
#include <iostream>
#include <map>
#include <sstream>
#include <string>
#include <utility>
#include <vector>
namespace sw {
inline std::string q(const std::string& s) {
  std::string o = "\"";
  for (unsigned char c : s) {
    if (c == '"' || c == '\\') { o += '\\'; o += (char)c; }
    else if (c == '\n') o += "\\n";
    else if (c < 0x20) { char b[8]; std::snprintf(b, sizeof b, "\\u%04x", c); o += b; }
    else o += (char)c;
  }
  return o + "\"";
}
inline std::string show(bool v) { return v ? "true" : "false"; }
inline std::string show(char v) { return q(std::string(1, v)); }
inline std::string show(int v) { return std::to_string(v); }
inline std::string show(long v) { return std::to_string(v); }
inline std::string show(long long v) { return std::to_string(v); }
inline std::string show(unsigned v) { return std::to_string(v); }
inline std::string show(unsigned long v) { return std::to_string(v); }
inline std::string show(unsigned long long v) { return std::to_string(v); }
inline std::string show(double v) {
  if (std::isnan(v)) return "NaN";
  if (std::isinf(v)) return v > 0 ? "Infinity" : "-Infinity";
  char b[40]; std::snprintf(b, sizeof b, "%.17g", v); return b;
}
inline std::string show(float v) { return show((double)v); }
inline std::string show(const std::string& v) { return q(v); }
inline std::string show(const char* v) { return q(v ? v : ""); }
template <class A, class B> std::string show(const std::pair<A, B>& p);
template <class T> std::string show(const std::vector<T>& v) {
  std::string o = "[";
  for (size_t i = 0; i < v.size(); i++) { if (i) o += ","; o += show(v[i]); }
  return o + "]";
}
template <class V> std::string show(const std::map<std::string, V>& m) {
  std::string o = "{"; bool first = true;
  for (const auto& kv : m) { if (!first) o += ","; first = false; o += q(kv.first) + ":" + show(kv.second); }
  return o + "}";
}
template <class A, class B> std::string show(const std::pair<A, B>& p) { return "[" + show(p.first) + "," + show(p.second) + "]"; }
}
'''


def run_cpp(code, tests):
    work = tempfile.mkdtemp(prefix="sw-")
    try:
        calls = "\n".join(
            f'  if (which == {i}) {{ try {{ auto __v = ({t["call"]}); std::cout << "{MARK}" << sw::show(__v) << std::endl; }} '
            f'catch (const std::exception& e) {{ std::cout << "{MARK}!" << e.what() << std::endl; }} return 0; }}'
            for i, t in enumerate(tests))
        program = (CPP_HARNESS + "\n#line 1 \"main.cpp\"\n" + code +
                   "\n#line 1 \"check\"\nint main(int argc, char** argv) {\n  int which = argc > 1 ? std::atoi(argv[1]) : -1;\n" + calls + "\n  return 0;\n}\n")
        with open(os.path.join(work, "main.cpp"), "w") as f:
            f.write(program)
        rc, _, err = run_proc(["g++", "-std=c++17", "-O1", "-w", "-o", "prog", "main.cpp"], work, cpu=COMPILE_SECONDS, wall=COMPILE_SECONDS + 5, memory=1024 * 1024 * 1024)
        if rc != 0:
            return verdicts(tests, [None] * len(tests), error=compile_error(err) if rc is not None else "The compiler took too long.")
        values = []
        logs = []
        for i in range(len(tests)):
            rc, out, err = run_proc(["./prog", str(i)], work)
            printed = [l for l in out.split("\n") if l and MARK not in l]
            logs.extend(printed)
            got = [l.split(MARK, 1)[1] for l in out.split("\n") if MARK in l]
            if rc is None:
                values.append(("err", "TimeoutError: the code ran too long (an endless loop?)"))
            elif got and got[-1].startswith("!"):
                values.append(("err", "Exception: " + got[-1][1:]))
            elif got:
                values.append(("ok", got[-1]))
            elif rc < 0 or rc >= 128:
                values.append(("err", crash(rc)))
            else:
                values.append(("err", "The program ended without giving a value."))
        return verdicts(tests, values, logs=[l[:300] for l in logs])
    finally:
        shutil.rmtree(work, ignore_errors=True)


def compile_error(stderr):
    """The first compiler error, from the learner's file (or the check that uses their code), in one line."""
    lines = [l for l in stderr.splitlines() if ": error:" in l or ": fatal error:" in l]
    if not lines:
        return "CompileError: " + (stderr.strip().splitlines() or ["the code did not compile"])[-1][:300]
    first = lines[0]
    where, _, msg = first.partition(": error: ") if ": error: " in first else first.partition(": fatal error: ")
    parts = where.split(":")
    line = parts[1] if len(parts) > 1 and parts[1].isdigit() else None
    if parts[0].endswith("check"):
        return f"CompileError: {msg.strip()} (in a check: is a function or its parameters named as the task says?)"
    return f"CompileError: {msg.strip()}" + (f" (line {line})" if line else "")


def crash(rc):
    sig = -rc if rc < 0 else rc - 128
    names = {11: "Segmentation fault (reading memory that isn't yours: an index past the end, or a bad pointer?)",
             6: "Aborted (an assertion failed or memory was freed twice?)", 8: "Floating point exception (dividing a whole number by zero?)",
             9: "Killed (too much memory?)"}
    if sig == 24:  # CPU time used up
        return "TimeoutError: the code ran too long (an endless loop?)"
    return "RuntimeError: " + names.get(sig, f"the program stopped with signal {sig}")


# ---------------------------------------------------------------- Python

def run_python(code, tests):
    work = tempfile.mkdtemp(prefix="sw-")
    try:
        with open(PY_HARNESS) as f:
            harness = f.read()
        driver = harness + "\nimport sys as _s\n_r = json.loads(_s.stdin.read())\n_s.stdout.write('" + MARK + "' + __sw_run(_r['code'], json.dumps(_r['tests'])))\n"
        with open(os.path.join(work, "driver.py"), "w") as f:
            f.write(driver)
        rc, out, err = run_proc(["python3", "-I", "-S", "driver.py"], work, stdin=json.dumps({"code": code, "tests": [{"call": t["call"]} for t in tests]}).encode())
        if rc is None or MARK not in out:
            return verdicts(tests, [("err", "TimeoutError: the code ran too long (an endless loop?)") if rc is None else ("err", (err.strip().splitlines() or ["Error"])[-1])] * len(tests), timed_out=rc is None)
        raw = json.loads(out.split(MARK, 1)[1])
        values = [("err", r["error"]) if r["got"] is None else ("ok", r["got"]) for r in raw["results"]]
        if raw["error"]:
            return verdicts(tests, [None] * len(tests), error=raw["error"], logs=raw["logs"])
        return verdicts(tests, values, logs=raw["logs"])
    finally:
        shutil.rmtree(work, ignore_errors=True)


# ---------------------------------------------------------------- JavaScript

JS_DRIVER = r'''
const vm = require('node:vm');
const req = JSON.parse(require('node:fs').readFileSync(0, 'utf8'));
const logs = [];
const show = (v) => { if (v === undefined) return 'undefined'; if (typeof v === 'number' && !Number.isFinite(v)) return String(v); try { return JSON.stringify(v) ?? String(v); } catch { return String(v); } };
const ctx = vm.createContext({ console: { log: (...a) => { if (logs.length < 50) logs.push(a.map((x) => (typeof x === 'string' ? x : show(x))).join(' ').slice(0, 300)); } } });
const out = { results: [], logs, error: null };
try { vm.runInContext(`"use strict";\n${req.code}\n;globalThis.__probe = (__e) => eval(__e);`, ctx, { timeout: 1500 }); }
catch (e) { out.error = `${e.name}: ${e.message}`; }
for (const t of req.tests) {
  if (out.error) { out.results.push(null); continue; }
  try { const v = vm.runInContext(`__probe(${JSON.stringify(t.call)})`, ctx, { timeout: 1500 }); out.results.push(['ok', show(v)]); }
  catch (e) { out.results.push(['err', /timed out/i.test(e.message) ? 'TimeoutError: the code ran too long (an endless loop?)' : `${e.name}: ${e.message}`]); }
}
process.stdout.write(JSON.stringify(out));
'''


def run_js(code, tests):
    work = tempfile.mkdtemp(prefix="sw-")
    try:
        with open(os.path.join(work, "driver.js"), "w") as f:
            f.write(JS_DRIVER)
        rc, out, err = run_proc(["node", "--max-old-space-size=128", "driver.js"], work, stdin=json.dumps({"code": code, "tests": tests}).encode(), memory=2 * 1024 * 1024 * 1024)
        if rc is None:
            return verdicts(tests, [("err", "TimeoutError: the code ran too long (an endless loop?)")] * len(tests), timed_out=True)
        raw = json.loads(out)
        values = [None if r is None else (r[0], r[1]) for r in raw["results"]]
        return verdicts(tests, values, error=raw["error"], logs=raw["logs"])
    finally:
        shutil.rmtree(work, ignore_errors=True)


RUNNERS = {"cpp": run_cpp, "python": run_python, "javascript": run_js}


def handle(req):
    lang = req.get("language")
    code = req.get("code")
    tests = req.get("tests")
    if lang not in RUNNERS or not isinstance(code, str) or not isinstance(tests, list):
        return 422, {"message": "Send language (cpp, python, javascript), code and tests."}
    if len(code) > MAX_CODE or len(tests) > MAX_TESTS:
        return 422, {"message": "The code or the list of checks is too long."}
    clean = []
    for t in tests:
        if not isinstance(t, dict) or not isinstance(t.get("call"), str) or len(t["call"]) > 400:
            return 422, {"message": "Each check needs a call."}
        clean.append({"name": str(t.get("name", t["call"]))[:120], "call": t["call"], "expect": t.get("expect")})
    with SLOTS:
        return 200, RUNNERS[lang](code, clean)


class Handler(BaseHTTPRequestHandler):
    def _send(self, status, body):
        data = json.dumps(body).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self):
        self._send(200 if self.path == "/up" else 404, {"ok": self.path == "/up"})

    def do_POST(self):
        token = os.environ.get("RUNNER_TOKEN", "")
        if self.path != "/run" or not token or self.headers.get("X-Runner-Token") != token:
            return self._send(404, {"message": "Not found"})
        size = int(self.headers.get("Content-Length") or 0)
        if size > 256 * 1024:
            return self._send(413, {"message": "Too large"})
        try:
            req = json.loads(self.rfile.read(size) or b"{}")
        except ValueError:
            return self._send(422, {"message": "Send JSON."})
        try:
            status, body = handle(req)
        except Exception:  # never leave the app hanging; the detail stays out of the logs (it may hold learner code)
            status, body = 500, {"message": "The runner could not run this code."}
        self._send(status, body)

    def log_message(self, *args):
        pass  # no learner code or results in the logs


if __name__ == "__main__":
    if len(sys.argv) > 1 and sys.argv[1] == "serve":
        ThreadingHTTPServer(("0.0.0.0", int(os.environ.get("PORT", "8080"))), Handler).serve_forever()
    else:
        status, body = handle(json.load(sys.stdin))
        print(json.dumps(body))
        sys.exit(0 if status == 200 else 1)
