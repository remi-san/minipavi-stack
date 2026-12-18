"""Connects to the gateway's WebSocket like the emulator, and checks that it sends
MiniPaviAcc's home page: the gateway reached the services container. Standard
library only, so CI installs nothing."""
import base64, os, socket, sys, time

host, port = "localhost", int(sys.argv[1]) if len(sys.argv) > 1 else 8182
sock = socket.create_connection((host, port), timeout=10)
key = base64.b64encode(os.urandom(16)).decode()
sock.sendall((f"GET / HTTP/1.1\r\nHost: {host}:{port}\r\nUpgrade: websocket\r\n"
              f"Connection: Upgrade\r\nSec-WebSocket-Key: {key}\r\n"
              "Sec-WebSocket-Version: 13\r\n\r\n").encode())
data, deadline = b"", time.time() + 15
while time.time() < deadline and len(data) < 2000:
    try:
        chunk = sock.recv(4096)
    except socket.timeout:
        break
    if not chunk:
        break
    data += chunk
head, _, frames = data.partition(b"\r\n\r\n")
if not head.startswith(b"HTTP/1.1 101"):
    sys.exit(f"no WebSocket handshake: {head[:80]!r}")
# MiniPaviAcc's home page asks for "Code ou URL du service"
if b"Code ou URL du service" not in frames:
    sys.exit(f"the gateway didn't send MiniPaviAcc's home page: {frames[:200]!r}")
print(f"the gateway sent MiniPaviAcc's home page ({len(frames)} bytes)")
