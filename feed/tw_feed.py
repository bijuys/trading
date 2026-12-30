"""
Tradingwise live feed — keeps one Fyers WebSocket open and streams ticks to your Tradingwise site.

Why: Fyers' REST data API is limited (Standard plan: 5/s, 50/min, 5,000/day). With this running,
the site reads prices, the futures order book and order flow from these ticks instead of calling Fyers.

Run it on any computer that stays on during market hours (your PC or a small VPS):
    pip install -r requirements.txt
    python tw_feed.py                     # reads site + key from feed.ini
    python tw_feed.py --site https://example.com --key YOUR_FEED_KEY

The Fyers token comes from the site (Admin → Settings → Fyers), so reconnect Fyers there each morning as usual;
this program notices the new token within a minute and reconnects by itself.
"""
import argparse
import configparser
import json
import os
import signal
import sys
import threading
import time

import requests
from fyers_apiv3.FyersWebsocket import data_ws

VERSION = "tw_feed/1.0"
HERE = os.path.dirname(os.path.abspath(__file__))


def log(*a):
    print(time.strftime("%H:%M:%S"), *a, flush=True)


# ----------------------------------------------------------------------------- settings
def settings():
    p = argparse.ArgumentParser(description="Stream Fyers ticks to Tradingwise")
    p.add_argument("--site", help="Your Tradingwise address, e.g. https://staging.tradingwise.in")
    p.add_argument("--key", help="Feed key from Admin → Settings → Live feed")
    a = p.parse_args()
    ini = configparser.ConfigParser()
    ini.read(os.path.join(HERE, "feed.ini"))
    site = a.site or os.environ.get("TW_SITE") or ini.get("feed", "site", fallback="")
    key = a.key or os.environ.get("TW_FEED_KEY") or ini.get("feed", "key", fallback="")
    if not site or not key or "your-" in site.lower() or "paste" in key.lower():
        sys.exit("Set your site address and feed key in feed.ini (or pass --site and --key).")
    return site.rstrip("/"), key.strip()


SITE, KEY = settings()
HEADERS = {"X-Feed-Key": KEY, "Accept": "application/json", "User-Agent": VERSION}


def fetch_config():
    r = requests.get(SITE + "/api/feed/config", headers=HEADERS, timeout=20)
    if r.status_code == 401:
        sys.exit("The site rejected the feed key. Copy it again from Admin → Settings → Live feed.")
    data = r.json()
    if not data.get("ok"):
        raise RuntimeError(data.get("error") or "Site returned an error")
    return data


# ----------------------------------------------------------------------------- shared state
lock = threading.Lock()
quotes, changed = {}, set()
depth, depth_changed = {}, set()
flow = []                     # [unix ts, price, qty, side]
ticks = []                    # tick timestamps for the ticks-per-minute counter
fut = {"sym": None, "vol": None, "ltp": None, "bid": 0.0, "ask": 0.0, "side": 0}


def num(v, d=0.0):
    try:
        return float(v)
    except (TypeError, ValueError):
        return d


def on_quote(m):
    sym = m.get("symbol")
    if not sym or m.get("ltp") is None:
        return
    now = time.time()
    t = int(num(m.get("exch_feed_time")) or num(m.get("last_traded_time")) or now)
    q = quotes.get(sym, {})
    q.update({
        "lp": num(m.get("ltp")), "ch": num(m.get("ch"), q.get("ch", 0)), "chp": num(m.get("chp"), q.get("chp", 0)),
        "open": num(m.get("open_price"), q.get("open", 0)), "high": num(m.get("high_price"), q.get("high", 0)),
        "low": num(m.get("low_price"), q.get("low", 0)), "prev_close": num(m.get("prev_close_price"), q.get("prev_close", 0)),
        "volume": num(m.get("vol_traded_today"), q.get("volume", 0)),
        "bid": num(m.get("bid_price"), q.get("bid", 0)), "ask": num(m.get("ask_price"), q.get("ask", 0)),
        "tbq": num(m.get("tot_buy_qty"), q.get("tbq", 0)), "tsq": num(m.get("tot_sell_qty"), q.get("tsq", 0)),
        "t": t,
    })
    quotes[sym] = q
    changed.add(sym)
    ticks.append(now)

    # Order flow on the Nifty future: classify each traded-volume increase by who crossed the spread
    if sym == fut["sym"]:
        vol, ltp = q["volume"], q["lp"]
        if fut["vol"] is not None and vol > fut["vol"]:
            dv = vol - fut["vol"]
            if fut["ask"] and ltp >= fut["ask"]:
                side = 1                       # paid the offer → buyer-initiated
            elif fut["bid"] and ltp <= fut["bid"]:
                side = -1                      # hit the bid → seller-initiated
            elif fut["ltp"] is not None and ltp != fut["ltp"]:
                side = 1 if ltp > fut["ltp"] else -1
            else:
                side = fut["side"]
            flow.append([t, ltp, dv, side])
            if side:
                fut["side"] = side
        if fut["vol"] is None or vol >= fut["vol"]:
            fut["vol"] = vol
        fut["ltp"] = ltp
        # quote-level best bid/ask (depth updates refine these)
        if q["bid"]:
            fut["bid"] = q["bid"]
        if q["ask"]:
            fut["ask"] = q["ask"]


def on_depth(m):
    sym = m.get("symbol")
    if not sym:
        return
    bids = [[num(m.get(f"bid_price{i}")), num(m.get(f"bid_size{i}")), int(num(m.get(f"bid_order{i}")))] for i in range(1, 6)]
    asks = [[num(m.get(f"ask_price{i}")), num(m.get(f"ask_size{i}")), int(num(m.get(f"ask_order{i}")))] for i in range(1, 6)]
    depth[sym] = {"bids": [b for b in bids if b[0] > 0], "asks": [a for a in asks if a[0] > 0]}
    depth_changed.add(sym)
    if sym == fut["sym"]:
        if bids and bids[0][0]:
            fut["bid"] = bids[0][0]
        if asks and asks[0][0]:
            fut["ask"] = asks[0][0]


def on_message(m):
    if not isinstance(m, dict):
        return
    kind = m.get("type")
    with lock:
        if kind in ("sf", "if"):
            on_quote(m)
        elif kind == "dp":
            on_depth(m)
        elif kind in ("cn", "sub", "ful", "unsub"):
            log("socket:", m.get("message") or m)
        elif m.get("s") == "error" or m.get("code", 0) < 0:
            log("socket error:", m)


# ----------------------------------------------------------------------------- socket
sock = None
subscribed = {"symbols": [], "depth": []}


def connect(cfg):
    global sock

    def onopen():
        sock.subscribe(symbols=cfg["symbols"], data_type="SymbolUpdate")
        if cfg.get("depth"):
            sock.subscribe(symbols=cfg["depth"], data_type="DepthUpdate")
        subscribed["symbols"], subscribed["depth"] = list(cfg["symbols"]), list(cfg.get("depth") or [])
        log(f"subscribed {len(cfg['symbols'])} symbols + depth {cfg.get('depth')}")
        sock.keep_running()

    sock = data_ws.FyersDataSocket(
        access_token=cfg["access_token"], log_path="", litemode=False, write_to_file=False, reconnect=True,
        on_connect=onopen, on_close=lambda m: log("socket closed:", m), on_error=lambda m: log("socket error:", m),
        on_message=on_message,
    )
    sock.connect()


def resubscribe(cfg):
    """Symbol list changed (new ATM options, new month's future): swap subscriptions on the open socket."""
    old, new = set(subscribed["symbols"]), set(cfg["symbols"])
    gone, added = sorted(old - new), sorted(new - old)
    try:
        if gone:
            sock.unsubscribe(symbols=gone, data_type="SymbolUpdate")
        if added:
            sock.subscribe(symbols=added, data_type="SymbolUpdate")
        if set(subscribed["depth"]) != set(cfg.get("depth") or []):
            if subscribed["depth"]:
                sock.unsubscribe(symbols=subscribed["depth"], data_type="DepthUpdate")
            sock.subscribe(symbols=cfg["depth"], data_type="DepthUpdate")
        subscribed["symbols"], subscribed["depth"] = list(cfg["symbols"]), list(cfg.get("depth") or [])
        if gone or added:
            log(f"subscriptions updated: +{len(added)} −{len(gone)}")
    except Exception as e:  # noqa: BLE001
        log("resubscribe failed, restarting:", e)
        restart()


def restart():
    log("restarting…")
    os.execv(sys.executable, [sys.executable] + sys.argv)


# ----------------------------------------------------------------------------- push loop
def push():
    with lock:
        now = time.time()
        while ticks and ticks[0] < now - 60:
            ticks.pop(0)
        payload = {
            "quotes": {s: quotes[s] for s in changed},
            "depth": {s: depth[s] for s in depth_changed},
            "flow": flow[:2000],
            "hb": {"symbols": len(subscribed["symbols"]), "tpm": len(ticks), "client": VERSION},
        }
        sent_flow = len(payload["flow"])
        changed.clear()
        depth_changed.clear()
    try:
        r = requests.post(SITE + "/api/feed/ingest", headers=HEADERS, json=payload, timeout=10)
        r.raise_for_status()
        with lock:
            del flow[:sent_flow]
        return True
    except Exception as e:  # noqa: BLE001
        with lock:  # resend these quotes next time
            changed.update(payload["quotes"].keys())
            depth_changed.update(payload["depth"].keys())
            if len(flow) > 20000:
                del flow[: len(flow) - 20000]
        log("push failed:", e)
        return False


def main():
    signal.signal(signal.SIGINT, lambda *_: (log("stopped"), os._exit(0)))
    while True:
        try:
            cfg = fetch_config()
            break
        except SystemExit:
            raise
        except Exception as e:  # noqa: BLE001
            log("waiting for the site:", e)
            time.sleep(30)
    fut["sym"] = cfg.get("flow_symbol")
    token = cfg["access_token"]
    log(f"{VERSION} → {SITE}: {len(cfg['symbols'])} symbols, order flow on {fut['sym']}")
    connect(cfg)

    every = max(0.5, float(cfg.get("push_every", 1)))
    last_cfg = time.time()
    while True:
        time.sleep(every)
        push()
        if time.time() - last_cfg >= 60:
            last_cfg = time.time()
            try:
                new = fetch_config()
            except SystemExit:
                raise
            except Exception as e:  # noqa: BLE001
                log("config refresh failed:", e)
                continue
            if new["access_token"] != token:
                log("Fyers token changed on the site — reconnecting")
                push()
                restart()
            if new.get("flow_symbol") != fut["sym"]:
                with lock:
                    fut.update({"sym": new.get("flow_symbol"), "vol": None, "ltp": None})
            resubscribe(new)


if __name__ == "__main__":
    main()
