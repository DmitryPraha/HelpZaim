# Product UI IA And Wireframes

## Goal

Rebuild the product UI around a simpler case-driven workflow:

1. `Landing`
2. `New Case`
3. `Case Workspace`
4. `Ready`

The product should feel like a focused legal-tech workspace, not a landing page mixed with a status console.

## Product Principles

- One primary action per screen.
- The system should explain only the next decision, not the whole pipeline.
- Internal processing states must not become user-facing stages unless they require user action.
- Summary first, evidence second, legal detail third.
- Marketing UI and product UI must be visually related but structurally separate.

## New Information Architecture

### 1. Landing

Purpose:
- explain the value proposition
- build trust
- move the user into case creation

Contains:
- hero
- "how it works" in 3 steps
- trust/security section
- what can be returned
- FAQ
- CTA to create a case

Primary CTA:
- `Загрузить договор`

Secondary CTA:
- `Как это работает`

### 2. New Case

Purpose:
- start the workflow with the lowest possible friction

Contains:
- upload zone
- supported formats
- consent checkbox
- optional advanced fields hidden by default

Primary CTA:
- `Начать проверку`

Secondary UI:
- compact trust note
- file requirements

Must not contain:
- long sidebars
- pricing blocks
- dense legal explanations

### 3. Case Workspace

Purpose:
- be the main product screen
- keep one persistent shell while case state changes

Case states inside workspace:
- `Parsing`
- `Review`
- `Generating`
- `Ready`
- `Failed`

Workspace structure:
- top case header
- primary content panel
- compact sticky summary rail
- optional evidence drawers / accordions

### 4. Ready

Purpose:
- present the final package clearly
- reduce ambiguity at the finish line

Contains:
- success state
- package composition
- download buttons
- next steps

Primary CTA:
- `Скачать PDF пакет`

Secondary CTA:
- `Скачать DOCX`
- `Скачать договор`
- `Пересобрать пакет`

## Route-Level Mapping

### Current -> Target

- `/` -> `Landing`
- `/upload` -> `New Case`
- `/upload/{uuid}` -> `Case Workspace`
- `/upload/{uuid}/review` -> stays as route, but visually becomes `Case Workspace / Review state`
- `/upload/{uuid}/download` -> `Ready`

## Step Model

### User-facing steps

Only four user-facing steps should exist:

1. `Загрузка`
2. `Проверка`
3. `Подтверждение`
4. `Готово`

### Internal states

These remain system states, not user-facing steps:

- queued
- processing
- generating
- retrying

## Visual Model

### Overall tone

- calm
- premium
- strict
- trustworthy
- intelligent

### Visual strategy

- soft atmospheric background
- one dominant surface per screen
- one summary rail
- restrained accent color
- high readability
- fewer equal-weight cards

### Surface hierarchy

- `Surface A`: primary work area
- `Surface B`: sticky summary rail
- `Surface C`: collapsible supporting information

## Wireframe 1: New Case

```text
+----------------------------------------------------------------------------------+
| Header                                                                           |
| Logo                              Why it works   FAQ            [Загрузить договор] |
+----------------------------------------------------------------------------------+

| Eyebrow: Новый кейс                                                              |
| H1: Загрузите договор и получите готовое заявление                               |
| Supporting text: один короткий абзац                                             |

+----------------------------------------------------+-----------------------------+
| PRIMARY UPLOAD SURFACE                             | TRUST PANEL                 |
|                                                    |                             |
|  [ Drag & drop zone ]                              |  Защищённая обработка       |
|  PDF / JPG / PNG                                   |  Файлы не публикуются       |
|  до 20 MB                                          |  Автоудаление               |
|                                                    |                             |
|  [ ] Согласие на обработку ПДн                     |                             |
|                                                    |                             |
|  [Начать проверку]                                 |                             |
|                                                    |                             |
|  Optional disclosure:                              |                             |
|  + Добавить номер договора / email                 |                             |
+----------------------------------------------------+-----------------------------+
```

### Notes

- The upload surface must dominate.
- The trust panel is secondary and shorter.
- Optional fields are collapsed.
- No progress bar is needed here.

## Wireframe 2: Case Workspace

```text
+----------------------------------------------------------------------------------+
| Header                                                                           |
+----------------------------------------------------------------------------------+

+----------------------------------------------------------------------------------+
| CASE HEADER                                                                      |
| Кейс #86d1...                     Статус: Проверка               Updated 1 min ago |
| file(1).pdf                                                                    |
+----------------------------------------------------------------------------------+

+------------------------------------------------------------+----------------------+
| PRIMARY PANEL                                              | SUMMARY RAIL         |
|                                                            |                      |
| H1: Мы нашли дополнительные услуги                         | Сумма к возврату     |
| One short explanatory line                                 | 4 200 ₽              |
|                                                            |                      |
| +--------------------------------------------------------+ | Кредитор             |
| | MAIN RESULT BLOCK                                      | | ООО МКК ...         |
| | Тип договора: Договор займа МФО                        | |                      |
| | Договор: № 26100508027                                 | | Договор             |
| | Дата: 01.02.2026                                       | | № 26100508027       |
| | Период охлаждения: действует                           | | 01.02.2026          |
| +--------------------------------------------------------+ |                      |
|                                                            | Период охлаждения    |
| Найденные услуги                                           | Действует            |
| 1. ... 500 ₽                                               |                      |
| 2. ... 1 900 ₽                                             | Recommended channel  |
| 3. ... 1 800 ₽                                             | info@...             |
|                                                            |                      |
| [Проверить данные и продолжить]                            |                      |
|                                                            |                      |
| Secondary disclosure:                                      |                      |
| > Показать источник и evidence                             |                      |
| > Показать юридические основания                           |                      |
+------------------------------------------------------------+----------------------+
```

### Notes

- This is the main product shell.
- The summary rail must remain stable while content changes.
- Evidence must be hidden by default.
- If parsing is in progress, only the primary panel content changes.

## Wireframe 3: Review State

```text
+----------------------------------------------------------------------------------+
| CASE HEADER                                                                      |
+----------------------------------------------------------------------------------+

+------------------------------------------------------------+----------------------+
| PRIMARY PANEL                                              | SUMMARY RAIL         |
|                                                            |                      |
| H1: Подтвердите данные перед сборкой                       | Сумма к возврату     |
| One short line: проверьте только то, что пойдёт в документ | 4 200 ₽              |
|                                                            |                      |
| SECTION 1. Что мы заполнили автоматически                  | Адресат              |
| [ФИО] [Телефон] [Email]                                    | ООО МКК ...          |
| [Паспорт] [Адрес]                                          | info@...             |
|                                                            |                      |
| SECTION 2. Куда вернуть деньги                             | Договор              |
| [Получатель] [Банк]                                        | № ...                |
| [Счёт] [БИК]                                               |                      |
| [ИНН] [КПП] [Корр. счёт]                                   |                      |
| [Загрузить скрин реквизитов]                               |                      |
|                                                            | Вложения             |
| SECTION 3. Подпись                                         | Паспорт: optional    |
| [ Signature canvas fixed area ]                            | Договор: included    |
| [Очистить]                                                 |                      |
|                                                            |                      |
| SECTION 4. Опциональные вложения                           |                      |
| [Загрузить копию паспорта]                                 |                      |
|                                                            |                      |
| Sticky footer: [Назад]                     [Собрать пакет] |                      |
+------------------------------------------------------------+----------------------+
```

### Notes

- Review should be a confirmation screen, not a giant form.
- The bank details block is the only dense form block.
- Signature must live in a fixed box with stable dimensions.
- The action bar should stay visible.

## Parsing State In Workspace

```text
+------------------------------------------------------------+----------------------+
| PRIMARY PANEL                                              | SUMMARY RAIL         |
|                                                            |                      |
| H1: Проверяем договор                                      | Файл                 |
| One line: обычно до 1 минуты                               | file(1).pdf          |
|                                                            |                      |
| [ animated progress line ]                                 | Статус               |
| OCR -> структура -> услуги -> черновик                     | В обработке          |
|                                                            |                      |
| Soft message: страницу можно не закрывать                  |                      |
+------------------------------------------------------------+----------------------+
```

### Notes

- No extra cards.
- No large warning blocks unless there is an actual problem.

## Ready Screen Wireframe

```text
+----------------------------------------------------------------------------------+
| Success state                                                                    |
| H1: Пакет документов готов                                                       |
| One line: основной PDF уже содержит заявление и приложения                       |
+----------------------------------------------------------------------------------+

+------------------------------------------------------+---------------------------+
| PRIMARY DOWNLOAD CARD                                | NEXT STEPS                |
|                                                      |                           |
| [Скачать PDF пакет]                                  | 1. Проверьте файл         |
|                                                      | 2. Отправьте адресату     |
| Secondary actions:                                   | 3. Сохраните подтверждение|
| [Скачать DOCX] [Скачать договор] [Инструкция]        |                           |
+------------------------------------------------------+---------------------------+
```

## Content Prioritization Rules

### Always visible

- current case state
- company
- contract number/date
- refund amount
- next action

### Visible on demand

- evidence
- contact point list
- extraction confidence
- legal explanation
- technical diagnostics

### Hidden from main flow

- infrastructure wording
- queue wording
- multi-step internal processing language
- debug terminology

## Component System Direction

### Keep

- existing card primitives
- header/footer shell
- current color softness as a base

### Rework

- step rail
- status cards
- review form layout
- download screen hierarchy

### Add

- case header component
- summary rail component
- disclosure evidence component
- sticky bottom action bar
- compact result stats component

## Typography Direction

- App UI: cleaner grotesk, stronger hierarchy, fewer decorative eyebrow labels
- Body copy: darker and denser, fewer helper paragraphs
- Legal output documents: fixed `Times New Roman`, `12 pt`

## UX Rules

- One dominant CTA per screen.
- Do not show more than one success/info state block above the fold.
- Do not repeat progress in multiple components.
- If a block does not influence the next user decision, collapse it.
- Screens should answer:
  - what happened
  - what matters
  - what do I do now

## Implementation Order

### Phase 1

- Refactor route-level page shells into the new IA
- Rebuild `upload` as `New Case`
- Rebuild `upload-show` as `Case Workspace`

### Phase 2

- Rebuild `upload-review` as `Case Workspace / Review`
- Add sticky summary rail and action bar
- Collapse evidence/legal details

### Phase 3

- Rebuild `upload-download` as `Ready`
- Remove redundant download cards
- Add compact next-steps module

### Phase 4

- Polish motion
- refine typography
- rebalance spacing
- align landing and product shells

