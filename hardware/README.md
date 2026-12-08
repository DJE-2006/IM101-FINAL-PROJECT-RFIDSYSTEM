# Optional ESP32 + RC522 reader
The kiosk page works with any USB RFID reader in keyboard mode. This sketch is the CC105 hardware plan:
an ESP32 reads the card with an RC522 module and POSTs `{"rfid_uid":"A1B2C3D4"}` to `api/attendance/tap.php`.
Wiring (RC522 -> ESP32): SDA 5, SCK 18, MOSI 23, MISO 19, RST 22, 3.3V, GND. Buzzer on pin 4.
Edit WIFI_SSID, WIFI_PASS and SERVER_URL (use the PC's LAN IP, e.g. http://192.168.1.10:8000) before uploading.
