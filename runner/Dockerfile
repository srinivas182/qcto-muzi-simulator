# P2c: the code runner. No network (internal compose network), no secrets, read-only root, non-root user; each run
# adds its own CPU, memory, file and time limits (run.py). Built and deployed with the app by deploy.sh.
FROM debian:bookworm-slim
RUN apt-get update \
 && apt-get install -y --no-install-recommends g++ python3 nodejs ca-certificates \
 && rm -rf /var/lib/apt/lists/* \
 && useradd --system --uid 10001 --home /runner runner
WORKDIR /runner
COPY runner/run.py /runner/run.py
COPY web/src/sim/workbench/harness.py /runner/harness.py
USER runner
ENV PORT=8080 TMPDIR=/tmp PYTHONDONTWRITEBYTECODE=1
EXPOSE 8080
HEALTHCHECK --interval=10s --timeout=3s --retries=5 CMD python3 -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8080/up', timeout=2)"
CMD ["python3", "/runner/run.py", "serve"]
