#!/usr/bin/env sh
# Tradingwise live feed for Linux / macOS / VPS. Keep it running with: nohup ./run_feed.sh &  (or a systemd service)
cd "$(dirname "$0")"
[ -f feed.ini ] || { cp feed.ini.example feed.ini; echo "Fill in feed.ini, then run again."; exit 1; }
python3 -m pip install -r requirements.txt --quiet
while true; do python3 tw_feed.py; echo "restarting in 10s"; sleep 10; done
