# Core AI: Bildinput in Moodle 5.1 und 5.2

Stand: 23. Juli 2026. Primärquellen: die offiziellen Branches [MOODLE_501_STABLE](https://github.com/moodle/moodle/tree/eb0393994d30c8aa3b17405199cadffb2872a6d7) und [MOODLE_502_STABLE](https://github.com/moodle/moodle/tree/519caca657e51b66970e00d45ab073de0c1b4b9c).

## Exakte Antwort

**Nein. Moodle Core AI 5.1 und 5.2 bietet keine öffentliche Core-AI-Action für Image-to-Text oder multimodalen Chat.** Es gibt keine Action, deren Konstruktor Bilddatei, Bild-URL oder Data-URI/Base64 entgegennimmt.

In beiden Branches existieren nur vier Actions: `generate_text`, `summarise_text`, `explain_text` und `generate_image` ([5.1](https://github.com/moodle/moodle/tree/eb0393994d30c8aa3b17405199cadffb2872a6d7/public/ai/classes/aiactions), [5.2](https://github.com/moodle/moodle/tree/519caca657e51b66970e00d45ab073de0c1b4b9c/public/ai/classes/aiactions)). `generate_text` nimmt ausschließlich `contextid`, `userid` und den String `prompttext` an ([5.1](https://github.com/moodle/moodle/blob/eb0393994d30c8aa3b17405199cadffb2872a6d7/public/ai/classes/aiactions/generate_text.php#L33-L45), [5.2](https://github.com/moodle/moodle/blob/519caca657e51b66970e00d45ab073de0c1b4b9c/public/ai/classes/aiactions/generate_text.php#L33-L45)).

Auch die offiziellen OpenAI- und Azure-Provider setzen diesen Vertrag als reine Text-Chat-Message um: `content` wird direkt aus `prompttext` gesetzt, ohne Bildteil (`image_url`), Datei oder Base64 ([OpenAI 5.2](https://github.com/moodle/moodle/blob/519caca657e51b66970e00d45ab073de0c1b4b9c/public/ai/provider/openai/classes/process_generate_text.php#L35-L75), [Azure 5.2](https://github.com/moodle/moodle/blob/519caca657e51b66970e00d45ab073de0c1b4b9c/public/ai/provider/azureai/classes/process_generate_text.php#L45-L82)). Die 5.1- und 5.2-Dateien dieser Actions/Prozessoren sind in diesem Punkt identisch.

`generate_image` bedeutet ausschließlich Text-zu-Bild: seine Argumente sind Prompt, Qualität, Seitenverhältnis, Anzahl und Stil ([5.2](https://github.com/moodle/moodle/blob/519caca657e51b66970e00d45ab073de0c1b4b9c/public/ai/classes/aiactions/generate_image.php#L35-L59)); der OpenAI-Provider sendet an die Images-Generation-API und verarbeitet deren Ausgabebild ([5.2](https://github.com/moodle/moodle/blob/519caca657e51b66970e00d45ab073de0c1b4b9c/public/ai/provider/openai/classes/process_generate_image.php#L101-L155)). Das ist keine Vision-Schnittstelle.

## Release-Folge für local_ai_task_guide

Eine Migration des Aufgabenchatbots auf Core AI würde in Moodle 5.1/5.2 die bestehende `itt`-Funktion (Bild an KI senden) verlieren. Der Core-Freitext für GPT-5 kann deshalb höchstens die reinen Textpfade (`chat`, Zusammenfassung) abdecken, nicht den jetzigen vollständigen Funktionsumfang.

Für einen marketplace-fähigen Release mit Bildinput bleibt `local_ai_manager` der passende Pfad. Die kleinste Lösung ist weiterhin eine GPT-5-Modellwahl im dortigen ChatGPT-Connector; eine Core-AI-Integration ist erst sinnvoll, wenn sie Bildinput bewusst aus dem Scope nimmt oder Moodle eine offizielle multimodale Action bereitstellt.
