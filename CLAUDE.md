# Camino Portugués da Costa 2026 — Projektkontext

Der Plan läuft als Web-App unter **pilger.milsh.com** (PHP 8 + MariaDB).
Quelle der Wahrheit sind die **Datenbank** und dieses Repo, nicht mehr die
statische Datei `camino-masterplan-2026.html` — die liegt nur noch als Referenz
der Ursprungsfassung dabei.

Projektstand, Absprachen und offene Punkte: **[HANDOVER.md](HANDOVER.md)**.
Technik: `docs/DEPLOYMENT.md`, `docs/DATENBANK.md`, `docs/API.md`.

## So wird hier gearbeitet

- Alles über GitHub, **kein Terminal-Kram für Sascha**.
- Wissen gehört in `.md`-Dateien, nicht in den Chatverlauf.
- Merge nach `main` löst den Deploy aus; Merge und Deploy macht Claude selbst.
- Etappen, Kosten, Packliste ändern heißt: `db/seed.php` für neue Datenbanken
  **und** eine Migration unter `db/migrations/` für die laufende — nicht nur das
  HTML anfassen.
- Was nicht sicher bekannt ist, wird nicht ausgedacht. Lieber „Mittel der
  Vorjahre" dranschreiben als eine Wettervorhersage erfinden, die es für
  September noch gar nicht gibt.

## PHP-Fassung ist festgenagelt

Das Image steht auf **`php:8.3.36-apache`** — der genauen Nummer, nicht dem
rollenden Tag. Grund ist die BSI-Warnung vom 21.10.2026 zu CVE-2026-109618 und
CVE-2026-109619 (PHP2Shell, CVSS 9.2, RCE ohne Anmeldung). Der Deploy zieht
mit `docker compose build --pull`, sonst bliebe ein gepatchtes Basis-Image im
Zwischenspeicher unbemerkt liegen.

Die Härtung dazu steht im Dockerfile (`memory_limit = -1`, `post_max_size =
32M`, `session.upload_progress` aus) und in der `docker-compose.yml`
(`mem_limit: 1g`). **Wer an diesen Werten dreht, liest vorher den Abschnitt in
HANDOVER.md** — jeder einzelne hängt an einer der beiden CVEs, und das
Dockerfile bricht den Build ab, wenn einer nicht mehr greift.

## Zutritt

Die Seite steht hinter einem Passwort — die ganze Seite, nicht nur das
Speichern. Gesetzt wird es in der Oberfläche beim ersten Aufruf. Solange keins
da ist, zeigt die Seite nichts als die Einrichtung. Zurücksetzen geht nur an der
Datenbank (`settings.auth_hash` und `auth_tokens` löschen).

**Eine Ausnahme: das Journal.** Unten im Seitenfuß lässt sich ein langer Link
erzeugen, mit dem die Familie mitlesen kann — ohne Passwort, nur mit dem
Geheimnis in der Adresse. Der Gast sieht das Journal samt Bildern und Videos,
**aber keine Sprachaufnahmen**, nicht die Bedienseite und nicht die
Schnittstelle. Ein neuer Link macht den alten sofort tot.

## Eckdaten

- Route: Porto → Santiago de Compostela, Caminho da Costa (Variante: Senda Litoral)
- Route 266 km, **251 km davon zu Fuß**, 12 Etappen, Ø ~21 km/Tag.
  Die 15 km Arcade → Pontevedra am 27.09. gehen nicht zu Fuß — siehe Etappen.
- Zeitraum: 17.09.–01.10.2026
- Kein Gepäcktransport — alles selbst tragen, Zielgewicht Rucksack < 8 kg

## Profil

47 J · 183 cm · sitzender Bürojob · Kraft Mo/Mi/Fr 45 Min · 7–10k Schritte/Tag
Gewicht 93 kg (Start 12.01.) → Ziel ~88 kg bis Abflug

## Ernährung

16:8 Intervallfasten · 1.600–1.800 kcal · 140–150 g Protein · kein Alkohol in den 6 Wochen

| Zeit | Was |
|---|---|
| 12:00 | Fasten brechen, 1 Portion Iso Clear |
| 12:30 | Mittagessen + Vitamin B |
| 15:00 | 2. Portion Iso Clear (gegen Zuckerlust) |
| 19:30 | Abendessen: Huhn/Fisch/großer Salat |
| 20:00 | Zähne putzen (Snack-Bremse) |
| 21:30 | Magnesium 300–400 mg + Zink 15–25 mg |

## Anreise

- Hinflug **gebucht**: 17.09.2026, TAP TP6682 (LH), FRA→OPO 13:50→15:40, direkt 2 h 50,
  danach Metro E (violett) bis Trindade
- Rückflug **gebucht** über Kiwi.com (Booking-ID 838426721), 235,00 € bezahlt,
  01.10.2026 in zwei Etappen: **SCQ 12:30 → Palma 14:25** (Vueling VY3981) und
  **Palma 16:20 → FRA 18:50** (TUI fly X32433). **Zwei getrennte Tickets** —
  in Palma wird selbst umgestiegen, 1 h 55 Zeit, „Connection protection" ist
  mitgebucht (bei Verspätung Kiwi anrufen, nicht die Airline).
  Zum Flughafen: **Linie 6A ab Hórreo (Estación Intermodal), Haltestelle 691** —
  **nicht** ab Praza de Galicia, die liegt nur in der Gegenrichtung und dort nur
  zum Aussteigen. Zwei Bauarten: *Lanzadera directa* (nur Hórreo ↔ Flughafen,
  ~20–25 Min, morgens 7:35 / 8:35 / **9:30** / 10:25 / 11:20 / 12:10) und
  *Servicio con paradas* (~40 Min, 7:45 / 8:15 / 8:45 / 9:15 / 9:45 / 10:15 /
  10:45). Empfohlen: **9:30 direkt, 9:55 am Flughafen**; losgehen 09:00. Bar
  beim Fahrer, Taxi als Rückfall ~23 €. Einen **Zug** zum Flughafen gibt es
  nicht. *(Aushang, gültig ab 28.05.2026.)*
- 18.09. Orga-Tag: Credencial an der Sé-Kathedrale Porto (~2 €, Reisepass mitnehmen),
  Terreiro da Sé, 4050-573 Porto, offen bis ~18:30, 1. Stempel

## Etappen

| # | Datum | Strecke | km | Rest bis SCQ |
|---|---|---|---|---|
| — | 17.–18.09. | Porto (Basislager, 2 Nächte) | — | 266 |
| E1 | 19.09. | Matosinhos → Vila do Conde (Start Metro A, Matosinhos Sul) | 20 | 246 |
| E2 | 20.09. | Vila do Conde → Esposende | 24 | 222 |
| E3 | 21.09. | Esposende → Viana do Castelo | 25 | 197 |
| E4 | 22.09. | Viana do Castelo → Caminha (Fährfahrplan checken!) | 26 | 171 |
| E5 | 23.09. | Caminha → Viladesuso/Oia (Fähre über den Minho, Grenze ESP, ab hier 2 Stempel/Tag) — **längste Etappe** | 27 | 144 |
| E6 | 24.09. | Viladesuso → Nigrán / Praia América | 21 | 123 |
| E7 | 25.09. | Nigrán → Vigo (Küstenweg über Saiáns) | 20 | 103 |
| E8 | 26.09. | Vigo → Arcade (Austern), danach **Fahrt** nach Pontevedra | 22 | 66 |
| — | 27.09. | *Arcade → Pontevedra, 15 km — **nicht zu Fuß**, wird gefahren* | — | — |
| E9 | 27.09. | Pontevedra → Caldas de Reis (Thermalort) | 22 | 44 |
| E10 | 28.09. | Caldas de Reis → Padrón | 19 | 25 |
| E11 | 29.09. | Padrón → **O Milladoiro** | 18 | 7 |
| E12 | 30.09. | O Milladoiro → Santiago (Praza do Obradoiro) | 7 | 0 |

Die Spalte **„Rest bis SCQ"** ist die Entfernung bis Santiago **entlang der
Route**, gemessen von dort, wo abends das Bett steht — deshalb fallen bei E8
die 15 gefahrenen Kilometer mit heraus (81 ab Arcade, 66 ab Pontevedra).
Gezählt wird ab 266, nicht ab 251; die Fortschrittsanzeige im Kopf rechnet
davon unabhängig mit den 251 gelaufenen.

Der letzte Tag ist mit Absicht kurz: sieben Kilometer, Ankunft gegen halb elf,
danach Pilgerbüro und **Pilgermesse um 12:00**. Nach dem ursprünglichen Plan —
25 km am 30. — wäre die Messe nicht zu schaffen gewesen.

Senda-Litoral-Variante möglich bis Viana do Castelo (Küste, flach, gelenkschonend);
danach läuft sie mit der Costa zusammen.

## Buchungsstand

- **Gebucht:** Porto, Carpe Diem Porto by Dualgroup, Deluxe Doppelzimmer,
  186,83 € gesamt (2 Nächte), zentral bei São Bento, Buchungsnr. 5888925188
- **Gebucht:** Vila do Conde (E1), Residencial Princesa do Ave, Einzelzimmer,
  19.–20.09., 78,00 € gesamt, Buchungsnr. 5656009787. Rua Dr. António José
  Sousa Pereira 261, 4480-807, Tel. +351 252 642 065 — rund 400 m vom Ortskern.
  Die Hausnummer steht in den Verzeichnissen mal als 261, mal als 395;
  verbindlich ist die Buchungsbestätigung.
- **Gebucht:** Esposende (E2), Hello Esposende, 20.–21.09., 74,00 € bezahlt,
  Buchungsnr. 5557270875. Rua Dom Dinis 8, 4740-267 — gut einen Kilometer
  nördlich des Ortskerns (Freguesia Marinhas), also schon in Laufrichtung für
  E3. Die Lage stammt aus dem Postleitzahlenregister, nicht aus der Buchung;
  die Entfernungsangaben der Portale widersprechen sich, deshalb steht auf der
  Seite nur die Adresse und ein Kartenlink auf den Namen.
- **Gebucht:** Viana do Castelo (E3), B&B HOTEL Viana do Castelo ★★★,
  Doppelzimmer, 21.–22.09., 65,00 €, Check-in ab 14:00, Check-out bis 12:00.
  Estrada da Papanata 74, 4900-462, Tel. +351 258 121 906 — rund anderthalb
  Kilometer **östlich** der Altstadt, also ein Umweg hin und am nächsten Morgen
  zurück. Am Empfang: **Check-in-Nummer B1541743170** und Ausweis auf denselben
  Namen. **Partnerangebot:** der Buchungsvertrag besteht mit LINKALL HONGKONG
  LIMITED, **Änderungen sind nicht möglich**; bei Problemen ist der
  Booking.com-Kundenservice zuständig, nicht der Empfang.
- **Gebucht:** Caminha (E4), Residencial Galo d'Ouro, Einzelzimmer, 22.–23.09.,
  56,50 € (51,89 Zimmer + 3,11 MwSt + 1,50 Übernachtungssteuer). Rua da
  Corredoura 15, 4910-133, Tel. +351 258 921 160 — 76 m vom Ortszentrum, eine
  Minute von der Torre do Relógio, kein Umweg. **Check-in nur 15:30–18:30,
  Check-out 08:30–11:30** (wichtig für die Fähre am nächsten Morgen).
  Nicht stornierbar, keine Änderungen, Vorauszahlung kann jederzeit fällig
  werden, kein Frühstück.
- **Gebucht:** Oia (E5), Hotel-Restaurante Glasgow ★★★, Einzelzimmer, 23.–24.09.,
  100,00 € (90,91 + 9,09 MwSt). Estrada Xeral 103, 36309 **Viladesuso**,
  Tel. +34 986 361 552. **Viladesuso liegt rund 4 km nördlich von Oia** — in
  Laufrichtung. Deshalb ist E5 jetzt 27 km und E6 nur noch 14 km; die Summe
  bleibt 266 km. Nicht stornierbar, keine Änderungen.
- **Gebucht:** Santiago (E12), Lemonade Stays, Standard-Einzelzimmer,
  30.09.–01.10., 76,95 € bezahlt, Buchungsnr. 6412320933. Rúa das Galeras 44,
  15705, Tel. +34 981 072 903 — rund 385 m von der Praza do Obradoiro.
  Check-in ab 15:00, Check-out bis 11:00 (der Bus zum Flughafen geht 9:30).
  Nicht stornierbar, keine Änderungen.
- **Gebucht:** Vigo (E7), Alda Estación Vigo, 25.–26.09., 57,00 €
  (inkl. 5,18 € MwSt). Calle Alfonso XIII 19, 36201 — 200 m vom Bahnhof
  Vigo-Urzáiz, im Geschäftsviertel nahe der Fußgängerstraße Príncipe; vom Hafen,
  wo der Küstenweg ankommt, rund 20 Minuten bergauf, dafür schon in
  Laufrichtung für E8. **Vorlage war die Buchungsübersicht, nicht die
  Bestätigung** („Letzter Schritt", keine Buchungsnummer) — Bestätigungsmail
  prüfen und die Nummer nachtragen.
- **Gebucht:** Nigrán (E6), HOTEL HOLIDAY camino de Santiago por la costa en
  playa América ★★★, Einzelbelegung, 24.–25.09., 50,00 € (inkl. 4,55 € MwSt).
  Carretera Vigo–Baiona (por la costa) 17, 36350 Nigrán — an der Praia América,
  rund 7 km hinter Baiona und damit schon in Laufrichtung. **Nicht geplant
  gewesen, aber der bessere Schnitt:** aus 14 und 27 km werden 21 und 20.
  Auf der Übersicht stand als Anreise der 25.09.; das wurde **telefonisch** auf
  die Nacht vom 24. geändert. Eine **Buchungsnummer gibt es nicht** — die
  Vorlage war die Übersicht, nicht die Bestätigung.
- **Gebucht:** Pontevedra für die **Nacht nach E8** (26.–27.09.), nicht nach E9.
  Virgen del Camino 53–55, 36001 Pontevedra, Tel. +34 986 85 59 04,
  Doppel-/Zweibettzimmer, **103,50 €**, Check-in ab 14:00, Check-out
  07:00–12:00, **nicht stornierbar** seit 25.09. 19:44. Der **Name des Hauses
  stand nicht auf der Bestätigung**, nur Adresse und Telefon; der Preis stammt
  aus der Zeile der Stornogebühr.
  **Das Bett liegt 15 km hinter dem Etappenziel.** Empfohlen: die geplanten
  22 km bis Arcade laufen, die 15 km zum Quartier fahren, am Sonntagmorgen
  zurückfahren und sie zu Fuß gehen — dann fehlt kein Meter. Dafür eine zweite
  Nacht dort (27.–28. ist ohnehin offen); am besten dieselbe Unterkunft
  verlängern, dann bleibt der Rucksack liegen.
- **Gebucht:** Caldas de Reis (E9), Apartamento Loft II Select Real,
  27.–28.09., **65,96 €** (inkl. 6,00 € MwSt), Buchungsnr. 6247972800.
  **Rúa Real 49 Bajo**, 36650 — am Haus steht „Select Real Apartments", „Bajo"
  ist das Erdgeschoss. Der Gastgeber schreibt selbst *„calle peatonal del
  centro del Pueblo"*: **Fußgängerzone im Ortskern**, kein Umweg.
  **Kein Empfang, also kein Stempel.** Check-in ab 14:00, Infotelefon
  +34 630 98 24 88. ⚠️ **Vorab zu schicken: vollständiger Name, Geburtsdatum
  und Passnummer** — in Spanien muss jede Unterkunft ihre Gäste melden (*parte
  de viajeros*), und ohne Rezeption passiert das vor der Ankunft. **Antwort
  gehört in den Booking-Nachrichtenverlauf**, nicht in eine Mail oder SMS.
- **Gebucht:** Padrón (E10), Huna Apartamentos, 28.–29.09., **73,50 €**
  (inkl. 6,68 € MwSt und Übernachtungssteuer), Buchungsnr. 5642460191.
  Travesía Iría 131, 15917 — Postleitzahl und Straßenname deuten auf **Iria
  Flavia**, rund 1 km nördlich des Ortskerns, also in Laufrichtung; abends ist
  der Ort nicht vor der Tür. Bewertung 9,4, die beste der Reise. Apartment →
  **kein Stempel**, Check-in-Zeit mit dem Gastgeber abstimmen.
  ⚠️ **Der Gastgeber warnt vor Betrug:** er verlangt **keine zusätzliche
  Zahlung** über die Buchung hinaus, und jede Kommunikation läuft **über
  booking.com**. Wer per Mail oder SMS nach Kartendaten fragt — auch wenn es
  nach Booking aussieht —, ist nicht er. Das gilt sinngemäß für alle
  Unterkünfte der Reise.
  **Die Unterscheidung, die zählt:** nach Name, Geburtsdatum und Passnummer
  darf ein spanischer Gastgeber fragen, das ist gesetzlich verlangt — und die
  Antwort geht in den Booking-Verlauf. Nach **Kartendaten** fragt keiner.
- **Gebucht:** O Milladoiro (E11), B&B HOTEL Santiago Milladoiro ★★,
  Doppelzimmer, 29.–30.09., **90,13 €**, Buchungsnr. 2457423459923289565.
  Rúa das Palmeiras, 15895 — Gemeinde Ames, am Südrand von Santiago, rund 7 km
  vor der Praza do Obradoiro. **Hotel mit Empfang, stempelt selbst.**
- **Alle Nächte sind gebucht.** Keine offene mehr bis zum Flug.
- ⚠️ **Die letzten 100 km sind nicht mehr durchgehend gelaufen.** Ab Vigo waren
  es 103 km; die 15 km Arcade → Pontevedra werden gefahren, die ununterbrochene
  Strecke vor Santiago beginnt damit in Pontevedra und ist **66 km** lang. Für
  die Compostela verlangt sind 100. Im Stempelheft stehen Arcade und Pontevedra
  am selben Tag, was sich wie ein 37-km-Tag liest. **Das ist bewusst so
  entschieden** und nicht versehentlich passiert.
- Budget-Ausrichtung: Pension/Hostal statt Hotel, ca. 50–110 €/Nacht
- **Nur Unterkünfte mit eigenem Zimmer** — kein Bett im Schlafsaal. Steht in
  jedem Budget-Ziel. Die Booking-Links können das nicht erzwingen: den Filter
  dafür gibt es auf booking.com nur in der Oberfläche (*Bettenart →
  Privatzimmer*), der URL-Parameter ist nicht öffentlich dokumentiert, und ein
  geratener Parameter könnte still auf null Ergebnisse filtern. Der Hinweis
  steht deshalb über den Etappen.
- **Albergue ≠ Hostal.** Ein *Albergue* ist die Pilgerherberge mit Schlafsaal,
  ein *Hostal* ein kleines günstiges Hotel mit eigenem Zimmer. Die beiden
  Wörter sehen sich ähnlich und meinen das Gegenteil.

## Kosten (Orientierung)

Unterkünfte ~70 €/Nacht × 12 ≈ 840 € · Verpflegung ~25–35 €/Tag ·
Gesamtbudget realistisch **1.400–1.900 €**.
Bereits fix: Hinflug 258,00 € · Rückflug 235,00 € · Porto 186,83 € ·
Vila do Conde 78,00 € · Esposende 74,00 € · Viana do Castelo 65,00 € ·
Caminha 56,50 € · Nigrán 50,00 € · Oia 100,00 € · Vigo 57,00 € ·
Pontevedra 103,50 € · Caldas de Reis 65,96 € · Padrón 73,50 € ·
O Milladoiro 90,13 € · Santiago 76,95 € · Credencial 2,00 €.
Gekauft: Wandersocken FALKE TK2 2× 57,26 € · Wandershorts maamgic 2× 55,98 € ·
Reiseapotheke & Hygiene 20,54 € (Compeed, Dr. Bronner's, Zahncreme, Deo) ·
Papiertüten 5,49 € (Tagesportionen Medikamente) · USB-C-Ladegerät 9,99 €.
**Nach der Reise, aus den Kartenumsätzen 17.09.–01.10.:**
Pilgerbüro Santiago 7,00 € · Verpflegung 301,65 € · Souvenirs 68,25 € ·
Nahverkehr 6,33 € · nicht zugeordnet, aber gezählt 37,50 €.
Erfasst damit **2.142,36 €** — über der Schätzung von 1.400–1.900 €.
**Nicht dazu gehören** (so entschieden): die Reiseversicherung, die
N26-Buchungen, Netflix, die Klarna-Raten (192,52 €) und alles, was vor dem
Abflug in Deutschland über die Karte ging — Aldi Süd am 17.09. und der Einkauf
vom 16.09. Die Reise fängt in Porto an.

Die Zahlen decken die ganze Reise ab, sind aber **nicht vollständig**:
**Bargeld taucht nirgends auf** — Fähre über den Minho, Bus zum Flughafen,
Stempel-Kaffees, Trinkgeld. Welche Buchung wohin gezählt wurde, steht in
HANDOVER.md.

## Equipment-Kernpunkte

- Rucksack 30–40 L mit Hüft- und Brustgurt + Regenhülle, voll gepackt < 8 kg
- Trailrunner max. gedämpft (Hoka/Altra), ½ Nr. größer, eingelaufen
- Zweilagige Socken (Wrightsock), morgens Füße mit Hirschtalg fetten
- ISDIN Fotoprotector Fusion Gel Sport LSF 50
- Powerbank Nitecore NB10000 (150 g), Ohropax
- **Seidenschlafsack** (Inlett) aus Hygienegründen — kein Schlafsack im eigentlichen
  Sinn, sondern ein eigenes Innentuch für fremde Betten. Ursprünglich war gar keiner
  geplant, weil Hotels und Pensionen Bettwäsche stellen. Beim Gewicht unkritisch.
- Waschen alle 2–3 Tage
- Flug: Messer & Flüssiges > 100 ml ins Aufgabegepäck, Powerbank ins Handgepäck.
  Steckdosen PT/ES = EU Typ F, kein Adapter nötig.

Packliste im HTML in 12 Kategorien (Rucksack, Füße, Wanderkleidung, Abend, Regen,
Sonnenschutz, Hygiene, Reiseapotheke, Supplements, Elektronik, Dokumente, Kleinkram).

## Countdown –5 kg (93 → ~88 kg) — Abschnitt ausgeblendet

Der Abschnitt ist seit dem Start auf dem Camino aus der Seite genommen; die
Daten stehen unverändert in `weight_weeks`. Der Google-Health-Block ist dabei
ins Tagebuch umgezogen, weil die Schritte und Kilometer daraus auf den
Etappenkarten und beim Tagebuch-Ausbau gebraucht werden.


~500–700 kcal Defizit, Protein hoch, Kraft Mo/Mi/Fr weiter — Fett verlieren, nicht Muskeln.
Montags nüchtern wiegen, Ist-Wert im HTML eintragen.

| Woche | Zeitraum | Ziel | Schritte | Lange Wanderung | Fokus |
|---|---|---|---|---|---|
| Start | 09.08. | 93,0 | Baseline | — | Ausgangswert |
| W1 | 11.–17.08. | 91,5 | 8–9k | 10 km | Defizit sauber, Wasser fällt |
| W2 | 18.–24.08. | 90,5 | 9–10k | 12–14 km | Protein hoch, Kraft halten |
| W3 | 25.–31.08. | 89,6 | 10–12k | 16 km | Trailrunner einlaufen |
| W4 | 01.–07.09. | 88,8 | 12k | 18–20 km mit Pack | Rucksack-Setup, < 8 kg |
| W5 | 08.–14.09. | 88,0 | 12–15k | 20+ km Generalprobe | alles durchspielen |
| W6 | 15.–17.09. | ~88 halten | locker | 1× 8 km | Taper, Beine frisch |

## Stempel

In Portugal reicht **ein** Stempel pro Tag, ab der spanischen Grenze (E5,
Übergang über den Minho) sind es **zwei**. Zusammen 21 für die ganze Strecke.
Wer da schludert, bekommt in Santiago keine Compostela — deshalb hat jeder Tag
auf der Seite seine Kästchen, und ein abgehakter Tag mit fehlendem Stempel sagt
das deutlich.

**Eine offizielle Karte der Stempelstellen gibt es nicht** — weder von der
Xunta noch vom Pilgerbüro. Auf der Seite stehen deshalb Suchen und keine
abgeschriebene Liste: am laufenden Tag aufgeklappt, mit Knöpfen, die **von der
aktuellen Position aus** suchen (Albergue, Turismo, Kirche, Concello, Café/Bar,
Apotheke). In der Praxis kommen die zwei Stempel fast nebenbei: einen gibt die
Unterkunft beim Einchecken, einen die Kaffeepause unterwegs — in Spanien hängt
es kaum jemand ins Fenster, man muss fragen: *„¿Tienen sello para la credencial,
por favor?"* Das Albergue stempelt immer, auch ohne dort zu schlafen.

## Tagebuch

Sprachnotiz oder getippt, dazu Fotos je Etappe. Alles landet zuerst in der
IndexedDB des Geräts und geht erst dann raus — auf dem Camino ist streckenweise
kein Netz, und ein Eintrag, der erst beim Hochladen entsteht, wäre dann weg.

Bilder gehören zum Eintrag, nicht nur zum Anlegen: mehrere auf einmal, in
mehreren Griffen nacheinander, und auch später noch am fertigen Eintrag.

**Videos gehen genauso** — dieselbe Auswahl, dieselbe Warteschlange. Das
Standbild greift das Handy selbst ab, im Container gibt es kein ffmpeg. Grenze
400 MB je Datei.

**Bilder und Videos gehen in Brocken von 1 MB hoch.** Bei Videos, weil sie
anders gar nicht durchpassen; bei Bildern, weil der Multipart-Weg auf diesem
Server mit „Es kam keine Datei an" scheitert, während JSON durchgeht — woran
das liegt, ist nie geklärt worden. Ein abgerissener Upload macht beim nächsten
Versuch dort weiter, wo er war: die Marke liegt in der Warteschlange, und der
Server sagt auf Nachfrage, wie viel schon da ist. Sprachnotizen gehen weiter
über `upload.php` — die kommen an, und was funktioniert, wird nicht angefasst.

Wo ein Bild entstanden ist, wird **auf dem Handy** aus dem Bild gelesen — vor
dem Verkleinern, weil die Leinwand die Metadaten sonst wegwirft. Fehlen sie,
fehlen sie; geraten wird nichts. Bilder von vor dem 24.09. haben keine.

Transkription (Whisper) und Ausbau (Claude) sind optional; ohne hinterlegte
Schlüssel bleibt die Aufnahme trotzdem erhalten und abspielbar.

Der Ausbau macht aus der Notiz einen fertigen Eintrag. Claude bekommt dazu den
Tag mitgeliefert, wie er wirklich war: Etappe und Zielort, Schritte, Strecke,
Kalorien und Puls aus dem Google-Health-Konto, Wetter, Höhenmeter und die Fotos
des Eintrags. Ergänzt werden darf nur, was in diesen Daten steht oder auf den
Bildern zu sehen ist — Gefühle, Begegnungen und Bewertungen ausschließlich aus
dem, was gesagt wurde.

**Die Heimfahrt hat einen eigenen Tag**, obwohl sie keine Etappe ist. Die
Auswahl „Zu welchem Tag?" zeigt unter den aktuellen Tagen **jeden Tag der
Reise** — sonst wäre sie am 01.10. ohne Ziel und nach der letzten Etappe ganz
leer. Wie weit die Reise reicht, steht in `settings` (`reise_ende`,
`reise_ende_name`).

**Das Original bleibt immer erhalten.** Die Aufnahme sowieso, und der Rohtext
in `text_raw` — der wird nie überschrieben. Jeder erneute Ausbau setzt wieder
darauf auf, nicht auf der ausgebauten Fassung.

## Gesundheit & Essen — eigene Seite

Unter **`/gesundheit`** (auch `/google`). **Der Camino-Plan bleibt, wie er
am 30.09. war** — was 2027 vorhat, steht woanders: zehn bis fünfzehn Kilo
runter, mit Sport und Essen. Geteilt werden Datenbank, Passwort und
Container; die Gesundheitsdaten liegen ohnehin seit dem Camino in
`health_days`.

**Die Ziele für 2027** (in `settings`, in der Oberfläche änderbar):
**2.400 kcal**, **160 g Protein**, Zielgewicht **78–83 kg** als Spanne.

Gerechnet, nicht geraten: Mifflin-St Jeor für 183 cm und 47 Jahre mal 1,5
(Bürojob, Kraft 3×) ergibt bei 93 kg rund 2.770 kcal Umsatz. 10–15 kg im Jahr
sind 0,19–0,29 kg/Woche, also **190–290 kcal Defizit** — gerundet 300.
⚠️ **Nicht mit dem Camino-Plan verwechseln:** dessen 1.600–1.800 kcal waren
ein Sprint über sechs Wochen mit rund 830 kcal Defizit. Über ein ganzes Jahr
wäre das die falsche Größenordnung und führt zum Abbruch.

Essen wird **in Worten** eingetippt, nicht in Zahlen — Claude schätzt die
Nährwerte einmal beim Eintragen. Der Rohtext bleibt erhalten, geschätzte
Zahlen stehen blasser da als nachgerechnete, und `offen` (Einträge ohne
Zahlen) steht überall mit dabei, damit eine zu niedrige Tagessumme nicht
nach einem guten Tag aussieht.

## Woher die Zahlen kommen

Die Uhr schickt nichts an diese App. **Uhr → Handy → Google-Konto → Server:**
die Uhr gleicht sich mit der Google-App ab, die App mit dem Konto, und der
Server holt es dort über die Google Health API ab. Abgeholt wird **jeden
Morgen um 6:40 von selbst** (die Morgenpost holt sieben Tage, bevor sie
schreibt) und **auf Knopfdruck** unter „Die Uhr" auf `/gesundheit`.

⚠️ **`public/gesundheit.php` ist Googles Rückkehr-Adresse** und steht so in
der Cloud Console. Kommt `?code=` oder `?error=` in der Adresse, übernimmt
`public/teile/google-rueckkehr.php` und die Seite wird gar nicht erst gebaut.
Wer die Datei ersetzt oder die Adresse ändert, zerlegt das Verbinden mit
Google — ohne dass es jemand merkt, bis jemand verbinden will.

## Morgenpost

Jeden Morgen um 6:40 eine Mail: was die Nacht war, was der gestrige Tag
hergab, was auffällt. **Die Zahlen rechnet der Server, die Sätze schreibt
Claude** — ein Sprachmodell, das selbst Durchschnitte bildet, verrechnet sich
irgendwann leise.

Drin: Schlaf (Dauer, Phasen, Einschlafzeit, Wachphasen), Ruhe- und
Durchschnittspuls, Schritte, Strecke, Kalorien, aktive Minuten, Gewicht.

**Nicht drin: Essen und Trinken.** Google hat dafür nur ein Schreibrecht
(`nutrition.writeonly`), kein Leserecht — hineinschreiben ja, herausholen
nein. **Apple Health geht gar nicht**, HealthKit liegt nur auf dem Gerät.

Eingerichtet wird in der Seite unter „Morgenpost" (Postfach, Passwort,
Empfänger, Schalter) — kein Terminal. Verschickt wird erst, wenn alles steht
*und* der Schalter umgelegt ist. Der Knopf **„Probe schicken"** verschickt
sofort eine; ein Trockenlauf prüft das Postfach nämlich gerade nicht.

**Schlaf braucht bei Google ein eigenes Recht.** Wer vor dieser Änderung
verbunden war, muss die Verbindung einmal neu herstellen, sonst bleibt der
Schlaf leer.

Technik und die Fallstricke (Schlaf über Mitternacht, 25 Einträge je Seite,
warum ein Schnitt mindestens drei Werte braucht): HANDOVER.md.

## Der Camino ist gelaufen

**30.09.2026:** angekommen auf der Praza do Obradoiro, Compostela abgeholt,
Pilgermesse besucht. 251 km zu Fuß von Porto, dreizehn Tage, jede Nacht in
einem eigenen Zimmer. Gepäck für den Rückflug ist nachgebucht.

Alles, was in der Liste darunter stand — Fährfahrplan, Buchungen, Gepäck,
Urkunde —, ist damit erledigt oder vorbei. Was bleibt, ist das, was aus der
Reise noch werden soll.

## Offene Punkte

- **Tagebuch-Schlüssel hinterlegen.** Ohne sie bleiben die Sprachnotizen
  Tonspuren: kein Text, kein Ausbau, und das Journal bleibt leer. Verloren ist
  nichts — die Aufnahmen liegen alle da, und der Ausbau setzt immer auf dem
  Original auf. Es lässt sich also hinterher in einem Rutsch nachholen.
  Ob sie liegen, sagt die Seite selbst: im Kasten „Sprachnotizen in Text
  verwandeln" stehen oben zwei Zeilen mit ✓ oder ○.
- **Videos hochladen**, jetzt im WLAN statt im Mobilnetz. Sie gehen in Brocken
  hoch und brechen nicht mehr ab; Grenze 400 MB je Datei.
- **Das Journal für die Familie freigeben** — der Knopf steht unten im
  Seitenfuß.
- **Bilder von vor dem 24.09. haben keine Koordinaten.** Auf dem Server sind
  sie nie angekommen; die Originale liegen aber noch auf dem Telefon. Wer sie
  nachtragen will, bräuchte einen Weg, die Originale noch einmal einzulesen.
- **Der Multipart-Fehler ist nie geklärt worden.** Bilder als Formular-Upload
  kamen auf diesem Server mit „Es kam keine Datei an" zurück, während JSON
  durchging. Umgangen ist es — alles geht jetzt stückweise —, verstanden nicht.
  Die Diagnose in `upload.php` steht bereit, falls es je wieder auftaucht.
