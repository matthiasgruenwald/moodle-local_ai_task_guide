# KI-Backends und Modellwahl

Stand: 23. Juli 2026. Untersucht wurden nur Primärquellen: Moodle 5.0 (`MOODLE_500_STABLE`, Commit `3087780`), der aktuelle Quellstand von [qtype_aitext](https://github.com/marcusgreen/moodle-qtype_aitext/tree/885ae8a1b571566e6dde2c85b991a815ef99e7e5), [tool_aiconnect](https://github.com/marcusgreen/moodle-tool_aiconnect/tree/7bb295e9e967d97248e75b337ba36a20a421d368) und [local_ai_manager](https://github.com/mebis-lp/moodle-local_ai_manager/tree/5b579672058a769070020af0b6d9135c08949983).

## Ergebnis

`qtype_aitext` schaltet drei **nicht austauschbare APIs** um. Die Auswahl betrifft nur den Fragetyp und ist keine gemeinsame Provider-Konfiguration für andere Plugins. Der Aufgabenchatbot benutzt derzeit ausschließlich `local_ai_manager`; er kann daher nicht durch die qtype-Einstellung auf Core AI oder `tool_aiconnect` umgestellt werden.

| Backend | Konfiguration und Modellwahl | Funktionsumfang / Steuerung | GPT-5-Fazit |
| --- | --- | --- | --- |
| Moodle Core AI | Pro Provider-Aktion in der Website-Administration. Der OpenAI-Provider hat neben Vorlagen ein Feld **Custom** für einen beliebigen Modellnamen. | Core-Aktion `generate_text`, Provider-/Action-Zuordnung, Moodle-Aktionsprotokoll und Privacy-Provider. | Für textfähige GPT-5-Modelle administrativ eintragbar; Parameter müssen zum jeweiligen Modell passen. |
| `local_ai_manager` | Instanzen je Tenant und Rolle, je Purpose einem Tool zugeordnet. Das Modell wird aus einer fest kodierten Auswahlliste des Connectors gewählt. | Quoten, Einwilligung, Tenant-/Rollen- und Capability-Prüfung, Request-Log, Zwecke wie `chat`, `itt` und `singleprompt`. | Mit dem aktuellen ChatGPT-Connector **nicht administrativ wählbar**: kein `gpt-5`/`gpt-5-mini` in der Auswahlliste. |
| `tool_aiconnect` | Website-Administration: Endpoint, API-Key, kommagetrennte Modellnamen, Temperatur usw. Der erste Modellname ist globaler Standard. | Direkter Chat-Completions-Request; einfache OpenAI-/Ollama-Ausrichtung, keine Purpose-/Tenant-/Quota-Schicht. | GPT-5 kann als freier String eingetragen werden. qtype speichert zwar ein Modell pro Frage, übergibt es aber nicht an `tool_aiconnect`; effektiv verwendet es den global ersten Wert. |

## Was qtype_aitext tatsächlich tut

Die drei Optionen werden in [seiner Settings-Datei](https://github.com/marcusgreen/moodle-qtype_aitext/blob/885ae8a1b571566e6dde2c85b991a815ef99e7e5/settings.php#L93-L106) angeboten. Seine Request-Verzweigung verwendet:

1. `local_ai_manager\manager($purpose)->perform_request(...)`;
2. Core `core_ai\aiactions\generate_text` und `core_ai\manager::process_action(...)`;
3. `tool_aiconnect\ai\ai()->prompt_completion(...)`.

Das ist im [qtype-Quellcode](https://github.com/marcusgreen/moodle-qtype_aitext/blob/885ae8a1b571566e6dde2c85b991a815ef99e7e5/question.php#L162-L219) direkt nachvollziehbar. Die Purpose-Werte `feedback` und `translate` erreichen nur `local_ai_manager`; Core bekommt immer `generate_text`, und `tool_aiconnect` kennt keine Zwecke.

Die Formularauswahl für einzelne qtype-Fragen liest `tool_aiconnect/model`, aber die eigentliche qtype-Anfrage erzeugt `new tool_aiconnect\\ai\\ai()` ohne dieses Modellargument. Der Konstruktor nimmt dann den ersten global konfigurierten Modellnamen. Damit ist die sichtbare Auswahl derzeit für echte Anfragen wirkungslos. Belege: [qtype-Formular](https://github.com/marcusgreen/moodle-qtype_aitext/blob/885ae8a1b571566e6dde2c85b991a815ef99e7e5/edit_aitext_form.php#L92-L101), [qtype-Aufruf](https://github.com/marcusgreen/moodle-qtype_aitext/blob/885ae8a1b571566e6dde2c85b991a815ef99e7e5/question.php#L210-L214), [aiconnect-Konstruktor](https://github.com/marcusgreen/moodle-tool_aiconnect/blob/7bb295e9e967d97248e75b337ba36a20a421d368/classes/ai/ai.php#L67-L72).

## Die Unterschiede im Detail

### Core AI

Der Core behandelt einen Prompt als Action. `qtype_aitext` nutzt konkret `generate_text`, sodass nur ein für diese Action konfigurierter Provider greift. Der OpenAI-Provider bietet im Aktionsformular eine Modellvorlage plus `custommodel`; bei „Custom“ wird der eingegebene Wert unverändert als `model` gespeichert. Siehe [Action-Formular](https://github.com/moodle/moodle/blob/MOODLE_500_STABLE/ai/provider/openai/classes/form/action_form.php#L81-L130) und [Modellfelder](https://github.com/moodle/moodle/blob/MOODLE_500_STABLE/ai/provider/openai/classes/form/action_form.php#L150-L199).

Das erklärt die beobachtete Freitexteinstellung: Sie gehört zum Core-OpenAI-Provider, nicht zu `qtype_aitext`. Sie ist für eine GPT-5-Konfiguration der kürzeste Weg, falls der Aufgabenchatbot künftig gegen Core AI integriert würde.

### local_ai_manager

Der Manager ist ein eigenständiges, umfangreicheres Subsystem: Er wählt Tool-Instanzen anhand von Purpose, Tenant und Benutzerrolle und prüft vor der Anfrage Capability, Tenant-Freigabe, Einwilligung, Sperre und Quote. Das ist in [manager.php](https://github.com/mebis-lp/moodle-local_ai_manager/blob/5b579672058a769070020af0b6d9135c08949983/classes/manager.php#L48-L181) implementiert. Instanzen speichern Endpoint, API-Key und Modell ([base_instance.php](https://github.com/mebis-lp/moodle-local_ai_manager/blob/5b579672058a769070020af0b6d9135c08949983/classes/base_instance.php#L35-L145)); die Ziele werden je Purpose/Rolle konfiguriert.

Der aktuelle ChatGPT-Connector beschränkt die Admin-Auswahl jedoch absichtlich: `get_models_by_purpose()` enthält GPT-3.5, GPT-4 und o1–o4, aber weder `gpt-5` noch `gpt-5-mini`; die Modellliste ist zugleich die Quelle der auswählbaren Werte. Siehe [Connector](https://github.com/mebis-lp/moodle-local_ai_manager/blob/5b579672058a769070020af0b6d9135c08949983/tools/chatgpt/classes/connector.php#L38-L71) und [Basisklasse](https://github.com/mebis-lp/moodle-local_ai_manager/blob/5b579672058a769070020af0b6d9135c08949983/classes/base_connector.php#L38-L77). Die einzelne Ausnahme `gpt-5.5` in der Temperaturbehandlung macht dieses Modell nicht auswählbar und löst das Problem nicht.

Für `local_ai_task_guide` ist das aktuell das relevante Backend: `send_message` ruft `chat` und `itt`, `generate_summary` `singleprompt` auf. Eine Core-AI-Umstellung wäre eine bewusste Integrationsänderung: sie müsste die vorhandene Conversation-/Bild-Übergabe, Fehlermeldungen und die lokale Datenschutz-/Zugriffssteuerung ersetzen oder neu abbilden.

### tool_aiconnect

`tool_aiconnect` ist kein Moodle-Core-AI-Provider und auch kein `local_ai_manager`-Tool. Es hat eine globale Einstellungsseite mit freien Textfeldern für Endpoint und Modellliste ([settings.php](https://github.com/marcusgreen/moodle-tool_aiconnect/blob/7bb295e9e967d97248e75b337ba36a20a421d368/settings.php#L36-L103)). Es sendet einen direkten, OpenAI-kompatiblen Chat-Completions-Request; Modell, Temperatur und Nachricht werden im Request aufgebaut ([ai.php](https://github.com/marcusgreen/moodle-tool_aiconnect/blob/7bb295e9e967d97248e75b337ba36a20a421d368/classes/ai/ai.php#L135-L165)). Damit ist ein Modellname wie `gpt-5` oder `gpt-5-mini` einfach konfigurierbar, vorausgesetzt Endpoint und API unterstützen ihn.

Es bietet dabei nicht die `local_ai_manager`-Schicht für Purpose, userbezogene Quoten, Tenant-Konfiguration oder Rechteprüfung. Zudem wird der Prompt bei `tool_aiconnect` als Systemnachricht mit Präfix `You ` versandt. Das ist für den Aufgabenchatbot kein Drop-in-Ersatz.

## Entscheidung für den Release

1. **Release-Blocker festhalten:** Der Aufgabenchatbot braucht ein administrativ nutzbares GPT-5-Modell, nicht zwingend die drei qtype-Backends.
2. **Kleinstmögliche passende Lösung:** Upstream-Fix/Erweiterung für `local_ai_manager` beantragen: eine administrativ kontrollierte freie Modell-Option (oder eine aktualisierte Allowlist) im ChatGPT-Connector, pro Purpose weiter validiert. Danach eine Chat- und eine Bild-zu-Text-Konfiguration mit den tatsächlich unterstützten GPT-5-Modellen testen.
3. **Nicht als Workaround:** `tool_aiconnect` nicht in `local_ai_task_guide` einbauen. Das würde zwei konkurrierende KI-Administrations- und Datenschutzpfade schaffen und die vorhandenen Manager-Funktionen verlieren.
4. **Option bei ausbleibendem Upstream-Fix:** Eine klar abgegrenzte Core-AI-Integration planen. Sie ist kein Konfigurationsschalter, sondern ein Feature mit eigener Abstraktion, Privacy- und Funktionsprüfung (besonders Conversation und `itt`).

Offene Sachfrage vor der Modellentscheidung: Welcher konkrete GPT-5-Modellname soll für `chat`, `singleprompt` und `itt` eingesetzt werden? Das muss gegen die bei euch lizenzierte OpenAI-/Azure-Bereitstellung und die jeweiligen API-Fähigkeiten geprüft werden; der Name allein garantiert keine Bildfähigkeit.
