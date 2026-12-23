#!/usr/bin/env python3
"""e-Gov 法令API v2 から法令の全文（XML 入りの JSON）を取って outputs/egov/<法令ID>.json に置く。
  /usr/bin/python3 scripts/egov_fetch.py [法令ID ...]   （省くと ksolar が使う法令を全部）"""
import pathlib
import sys
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "outputs" / "egov"
LAWS = {
    "339AC0000000170": "電気事業法",
    "340CO0000000206": "電気事業法施行令",
    "407M50000400077": "電気事業法施行規則",
    "423AC0000000108": "再生可能エネルギー電気の利用の促進に関する特別措置法",
    "424M60000400046": "再生可能エネルギー電気の利用の促進に関する特別措置法施行規則",
}
UA = {"User-Agent": "ksolar-verify/0.1"}


def fetch(law_id):
    OUT.mkdir(parents=True, exist_ok=True)
    req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers=UA)
    (OUT / f"{law_id}.json").write_bytes(urllib.request.urlopen(req, timeout=120).read())


if __name__ == "__main__":
    for i in sys.argv[1:] or LAWS:
        try:
            fetch(i); print(i, LAWS.get(i, ""), "ok")
        except Exception as e:
            print(i, LAWS.get(i, ""), "NG", e)
