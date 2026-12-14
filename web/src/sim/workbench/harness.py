# P2b-1 / P2c: the Python harness. One file, used by the learner's browser (Pyodide), HQ "Check this job", the
# checking engine in CI and the server runner (runner/run.py), so Python behaves the same everywhere.
# __sw_run(code, tests_json) -> JSON: each check's value as JSON (or its error) and the printed lines.
# __sw_notebook(cells_json) -> JSON: each cell's output, running in order from a clean start.
# An endless loop is stopped by a step limit counted on the learner's own lines.
SW_STEP_LIMIT = 300000
import sys, io, json, builtins

class SWStepLimit(BaseException):
    pass

def __sw_json(v):
    def default(o):
        if isinstance(o, (set, frozenset)):
            try:
                return sorted(o)
            except TypeError:
                return list(o)
        return repr(o)
    return json.dumps(v, default=default)

def __sw_error(e, steps):
    if isinstance(e, SWStepLimit):
        return "TimeoutError: the code ran too long (an endless loop?)"
    line = None
    tb = e.__traceback__
    while tb is not None:
        if tb.tb_frame.f_code.co_filename == "main.py":
            line = tb.tb_lineno
        tb = tb.tb_next
    if isinstance(e, SyntaxError) and e.filename == "main.py":
        line = e.lineno
    text = type(e).__name__ + ": " + (e.msg if isinstance(e, SyntaxError) else str(e))
    return text + (" (line %d)" % line if line else "")

def __sw_ns(shown):
    def no_input(*a):
        raise RuntimeError("input() is not used here: the checks pass values to your function")
    def table(rows, headers=None):
        rows = [list(r.values()) if isinstance(r, dict) else list(r) if isinstance(r, (list, tuple)) else [r] for r in list(rows)[:200]]
        shown.append({"kind": "table", "headers": [str(h) for h in headers] if headers else None, "rows": [[__sw_cell(v) for v in r] for r in rows]})
    def plot(points, lines=None, title=None):
        pts = []
        for p in list(points)[:200]:
            if isinstance(p, dict):
                pts.append([str(p.get("name", "")), float(p["e"]), float(p["n"])])
            else:
                name, e, n = p
                pts.append([str(name), float(e), float(n)])
        shown.append({"kind": "plot", "title": str(title) if title else None, "points": pts,
                      "lines": [[str(a), str(b)] for a, b in (lines or [])][:200]})
    return {"__name__": "__main__", "input": no_input, "table": table, "plot": plot}

def __sw_cell(v):
    if isinstance(v, float):
        return round(v, 6)
    if isinstance(v, (int, str, bool)) or v is None:
        return v
    return repr(v)

def __sw_notebook(cells_json, limit=SW_STEP_LIMIT):
    import ast
    cells = json.loads(cells_json)
    shown = []
    ns = __sw_ns(shown)
    steps = [0]
    def local(frame, event, arg):
        if event == "line":
            steps[0] += 1
            if steps[0] > limit:
                raise SWStepLimit()
        return local
    def tracer(frame, event, arg):
        return local if frame.f_code.co_filename == "main.py" else None
    out = []
    old = sys.stdout
    try:
        for src in cells:
            buf = io.StringIO()
            sys.stdout = buf
            del shown[:]
            cell = {"logs": [], "value": None, "shown": [], "error": None}
            steps[0] = 0
            try:
                tree = ast.parse(src, "main.py")
                last = tree.body.pop() if tree.body and isinstance(tree.body[-1], ast.Expr) else None
                sys.settrace(tracer)
                try:
                    exec(compile(tree, "main.py", "exec"), ns)
                    if last is not None:
                        v = eval(compile(ast.Expression(last.value), "main.py", "eval"), ns)
                        if v is not None:
                            cell["value"] = __sw_json(v)
                finally:
                    sys.settrace(None)
            except BaseException as e:
                cell["error"] = __sw_error(e, steps)
            cell["logs"] = [l[:300] for l in buf.getvalue().splitlines()[:50]]
            cell["shown"] = list(shown)
            out.append(cell)
            if cell["error"] is not None:
                break
    finally:
        sys.settrace(None)
        sys.stdout = old
    return json.dumps(out)

def __sw_run(code, tests_json, limit=SW_STEP_LIMIT):
    tests = json.loads(tests_json)
    out = io.StringIO()
    steps = [0]
    def local(frame, event, arg):
        if event == "line":
            steps[0] += 1
            if steps[0] > limit:
                raise SWStepLimit()
        return local
    def tracer(frame, event, arg):
        return local if frame.f_code.co_filename == "main.py" else None
    ns = __sw_ns([])
    result = {"results": [], "logs": [], "error": None}
    old = sys.stdout
    sys.stdout = out
    try:
        try:
            compiled = compile(code, "main.py", "exec")
            sys.settrace(tracer)
            try:
                exec(compiled, ns)
            finally:
                sys.settrace(None)
        except BaseException as e:
            result["error"] = __sw_error(e, steps)
        for t in tests:
            if result["error"] is not None:
                result["results"].append({"got": None, "error": "not run"})
                continue
            steps[0] = 0
            sys.settrace(tracer)
            try:
                v = eval(compile(t["call"], "check", "eval"), ns)
                sys.settrace(None)
                result["results"].append({"got": __sw_json(v), "error": None})
            except BaseException as e:
                sys.settrace(None)
                result["results"].append({"got": None, "error": __sw_error(e, steps)})
    finally:
        sys.settrace(None)
        sys.stdout = old
    result["logs"] = [l[:300] for l in out.getvalue().splitlines()[:50]]
    return json.dumps(result)
