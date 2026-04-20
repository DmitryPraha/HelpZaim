# Java Analysis Production Service

Этот документ фиксирует минимально зрелый production-контур для Java OCR / analysis слоя.

## Цель

Java-сервис не должен:

- подниматься через `mvn spring-boot:run` из Laravel в production
- зависеть от локального shell `PATH`
- стартовать только после ручного перезапуска сервера

Он должен жить как отдельный сервис с:

- отдельным runtime
- healthcheck
- автоперезапуском
- отдельными логами
- внутренним URL для Laravel

## Рекомендуемый вариант №1: Docker

Используйте:

- [java-refund-service/Dockerfile](/Users/tuckyoy/PhpstormProjects/helpzaim/java-refund-service/Dockerfile)
- [deploy/docker-compose.production.example.yml](/Users/tuckyoy/PhpstormProjects/helpzaim/deploy/docker-compose.production.example.yml)

Требования:

- `DOCUMENT_ANALYSIS_DRIVER=java_api`
- `JAVA_REFUND_BASE_URL=http://java-analysis-worker:8080/api/v1`
- `JAVA_REFUND_TOKEN` задан
- `DOCUMENT_ANALYSIS_JAVA_AUTO_START_LOCAL=false`
- `DOCUMENT_ANALYSIS_JAVA_CLI_FALLBACK_ENABLED=false`

## Рекомендуемый вариант №2: systemd

Шаблоны:

- [deploy/systemd/helpzaim-java-analysis.service.example](/Users/tuckyoy/PhpstormProjects/helpzaim/deploy/systemd/helpzaim-java-analysis.service.example)
- [deploy/systemd/helpzaim-java-analysis.env.example](/Users/tuckyoy/PhpstormProjects/helpzaim/deploy/systemd/helpzaim-java-analysis.env.example)
- [deploy/systemd/helpzaim-java-analysis-healthcheck.service.example](/Users/tuckyoy/PhpstormProjects/helpzaim/deploy/systemd/helpzaim-java-analysis-healthcheck.service.example)
- [deploy/systemd/helpzaim-java-analysis-healthcheck.timer.example](/Users/tuckyoy/PhpstormProjects/helpzaim/deploy/systemd/helpzaim-java-analysis-healthcheck.timer.example)

Минимальный путь:

1. Собрать jar:
   `mvn -DskipTests package`
2. Положить jar в `/opt/helpzaim/java-refund-service/app.jar`
3. Создать env-файл в `/etc/helpzaim/java-analysis.env`
4. Включить сервис:
   - `systemctl enable --now helpzaim-java-analysis.service`
   - `systemctl enable --now helpzaim-java-analysis-healthcheck.timer`

## Что должен проверять Laravel

Перед запуском в интернет команда:

`php artisan security:production-readiness --strict`

должна показывать, что:

- `DOCUMENT_ANALYSIS_DRIVER=java_api`
- `JAVA_REFUND_BASE_URL` задан
- `JAVA_REFUND_TOKEN` задан
- `JAVA_HEALTHCHECK_FAIL_CLOSED=true`
- `JAVA_AUTO_START_LOCAL_IN_PRODUCTION=false`

## Почему это launch-critical

Если Java живёт как “локальный процесс, который иногда поднимает Laravel”, то после рестартов сервера будут:

- случайные падения OCR
- пустые результаты анализа
- ложные `analysis_failed`
- потеря доверия к продукту

Production-ready состояние здесь — это отдельный внутренний сервис, а не dev-mode bridge.
