# Domain Docs

This repository uses a single-context domain layout.

## Local Plugin Docs

- Domain glossary: [../../GLOSSARY.md](../../GLOSSARY.md)

- Plugin overview: [../../README.md](../../README.md)
- Historical repo/reference decision: [../adr/0009-local-ai-task-guide-eigenes-repo-moo-gpt-lebende-referenz.md](../adr/0009-local-ai-task-guide-eigenes-repo-moo-gpt-lebende-referenz.md)

## Legacy Reference

`moo-gpt` is an older reference, not this project. Use these files only when the
current `local_ai_task_guide` docs/code do not contain the needed historical context:

- Legacy PRD: [/opt/ref/moo-gpt/docs/plans/prd-local-ai-task-guide-aufgabenbot.md](/opt/ref/moo-gpt/docs/plans/prd-local-ai-task-guide-aufgabenbot.md)
- Legacy domain glossary: [/opt/ref/moo-gpt/GLOSSARY.md](/opt/ref/moo-gpt/GLOSSARY.md)
- Legacy Moodle notes: [/opt/ref/moo-gpt/docs/moodle.md](/opt/ref/moo-gpt/docs/moodle.md)
- Legacy architecture notes: [/opt/ref/moo-gpt/docs/architecture.md](/opt/ref/moo-gpt/docs/architecture.md)

## Consumer Rules

- Prefer this repo's code and tests for project decisions.
- Treat older `moo-gpt` references in local docs as historical unless the user says otherwise.
- Use `/opt/ref/moo-gpt` only as legacy source material.
- Do not copy old reference behaviour blindly into this Moodle plugin.
- Flag conflicts between local docs/code and legacy reference docs before implementing.
