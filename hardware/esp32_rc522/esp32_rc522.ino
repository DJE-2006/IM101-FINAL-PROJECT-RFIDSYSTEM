// ESP32 + RC522 RFID reader -> RFID Attendance API (api/attendance/tap.php)
// Libraries: MFRC522 (miguelbalboa), ArduinoJson. Board: ESP32 Dev Module.
#include <WiFi.h>
#include <HTTPClient.h>
#include <SPI.h>
#include <MFRC522.h>
#include <ArduinoJson.h>

const char* WIFI_SSID  = "your-wifi";
const char* WIFI_PASS  = "your-password";
const char* SERVER_URL = "http://192.168.1.10:8000/api/attendance/tap.php";
const char* DEVICE_KEY = "your-device-key";   // = KIOSK_DEVICE_KEY in includes/config.php

#define SS_PIN 5
#define RST_PIN 22
#define BUZZER 4
MFRC522 rfid(SS_PIN, RST_PIN);

void beep(int times, int ms) {
  for (int i = 0; i < times; i++) { digitalWrite(BUZZER, HIGH); delay(ms); digitalWrite(BUZZER, LOW); delay(80); }
}

void setup() {
  Serial.begin(115200);
  pinMode(BUZZER, OUTPUT);
  SPI.begin();
  rfid.PCD_Init();
  WiFi.begin(WIFI_SSID, WIFI_PASS);
  while (WiFi.status() != WL_CONNECTED) { delay(500); Serial.print("."); }
  Serial.println("\nWiFi connected");
}

void loop() {
  if (!rfid.PICC_IsNewCardPresent() || !rfid.PICC_ReadCardSerial()) return;

  String uid = "";
  for (byte i = 0; i < rfid.uid.size; i++) {
    if (rfid.uid.uidByte[i] < 0x10) uid += "0";
    uid += String(rfid.uid.uidByte[i], HEX);
  }
  uid.toUpperCase();
  Serial.println("Card: " + uid);

  HTTPClient http;
  http.begin(SERVER_URL);
  http.addHeader("Content-Type", "application/json");
  int code = http.POST("{\"rfid_uid\":\"" + uid + "\",\"device_key\":\"" + String(DEVICE_KEY) + "\"}");
  if (code > 0) {
    JsonDocument doc;
    deserializeJson(doc, http.getString());
    bool ok = doc["ok"];
    Serial.println(doc["message"].as<String>());
    ok ? beep(1, 150) : beep(3, 80);          // 1 beep = recorded, 3 beeps = rejected
  } else {
    Serial.println("Server not reachable");
    beep(5, 50);
  }
  http.end();
  rfid.PICC_HaltA();
  delay(1500);
}
