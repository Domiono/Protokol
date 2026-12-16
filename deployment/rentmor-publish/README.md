# RentMor — stała publikacja przez GitHub Actions

Właściciel zaakceptował stały proces 15.12.2026. Workflow `.github/workflows/booking-deploy.yml` służy do **ręcznego**, kontrolowanego publikowania zmian kodu serwera. Samo scalenie PR nie publikuje plików. Workflow używa sekretów hostingu dopiero w kroku publikacji (nie w testach PR).

## Przygotowanie kolejnej publikacji
1. Scalić i przetestować zmiany w `main`.
2. W osobnym, przeglądanym PR zaktualizować `deployment/rentmor-publish/release.json`: unikalne `release_id`, pełny SHA commitu `base_commit` (poprzednio wdrożona podstawa), pełny SHA `target_commit` (z przetestowanymi zmianami) oraz dokładną listę plików serwera. Każda zmiana jest przekształcana w kontekstowy patch Git — **nowsze zmiany na hostingu są zachowywane**, a konflikt przerywa publikację.
3. Uruchomić kontrole CI i uzyskać wyraźną zgodę właściciela na publikację tej wersji.
4. Z poziomu GitHub → Actions → **Publish an approved RentMor server release** → Run workflow (gałąź `main`) wprowadzić identyfikator z manifestu. W przyszłości nie trzeba tworzyć nowego workflow.
5. Sprawdzić wynik runu, odczyt zwrotny i publiczne API. W razie konfliktu NIE używać wymuszonego nadpisania; ustalić aktualny kod hostingu i opracować nowy patch.

## Zabezpieczenia
- Tylko `workflow_dispatch` z `main`, read-only token checkout, zakaz uruchamiania z PR lub forków.
- Weryfikacja pełnych SHA i przynależności testowanego `target_commit` do `main`.
- Tylko jawnie wymienione pliki `server/*.php|js|css`, bez danych, konfiguracji, backupów i sekretów; brak zmian APK.
- PHP lint zmienionych plików, testy syntetycznych danych API, przed zapisem dokładne sprawdzenie kontekstu patcha w aktualnym pliku serwera.
- Prywatne kopie oryginału na hostingu (0700/0600), sprawdzenie SFTP odczytem zwrotnym, kontrola niezalogowanego API, próba automatycznego przywrócenia w razie błędu.
- Po pomyślnej publikacji zapisać numer runu i stan produkcji w dzienniku projektu; nie powtarzać starego manifestu na nowych źródłach.

## Publikacja 15.12.2026
`release_id: rentmor-sync-fixes-20261215`; tylko `protocol_sync.php`. Źródło poprawek: PR #175 (ponawianie utworzenia sprzętu) i PR #176 (atomowy zapis zdjęć). Żadnych operacji na prywatnych rezerwacjach, rzeczywistych danych najmu, cenach i APK.

**Ważne:** obecność tych plików na GitHubie nie potwierdza produkcyjnej publikacji. Wynik trzeba odczytać z GitHub Actions.
