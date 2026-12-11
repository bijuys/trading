@echo off
rem Tradingwise live feed for Windows: double-click to start, close the window to stop.
cd /d "%~dp0"
if not exist feed.ini (
  copy feed.ini.example feed.ini >nul
  echo Fill in feed.ini ^(site address and feed key^), save it, then run this again.
  notepad feed.ini
  exit /b
)
python -m pip install -r requirements.txt --quiet --disable-pip-version-check
:loop
python tw_feed.py
echo Feed stopped - restarting in 10 seconds (close this window to quit)
timeout /t 10 >nul
goto loop
