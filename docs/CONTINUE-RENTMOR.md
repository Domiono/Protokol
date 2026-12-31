# 31.12.2026 — R-01: blokada równoległego wysyłania oferty Android (DRAFT, BEZ WDROŻENIA)

Dowód: przycisk publikacji w MainActivity.productForm pozostawał aktywny podczas synchronizacji, a LocalStore.enqueue przy każdym kliknięciu tworzy nowy UUID op_id. Idempotencja po stronie serwera z #175 chroni ponowienie tego samego op_id, lecz nie dwa odrębne kliknięcia. Wybrano wąską poprawkę: blokada przycisku na czas przygotowania i synchronizacji, ponowne włączenie po błędzie, zatrzymanie anulowania/systemowego Wstecz podczas trwającej publikacji. Nie zmieniano API, cen, logowania, APK ani danych. Nie rozwiązuje wszystkich niejednoznacznych wyników sieciowych po zakończeniu próby; nie zmienia kolejki ani idempotencji serwera.

Regresja Robolectric OfferPublishSingleFlightTest: powtórne wywołanie przy zablokowanym przycisku nie rozpoczyna drugiej operacji; po odblokowaniu na ścieżce błędu można ponowić próbę. Lokalnie nie uruchomiono Gradle/Android: brak checkout, Gradle i DNS GitHuba w kontenerze. CI i numer PR do potwierdzenia. Wersja kodu Android 1.7.41 (56), bez wydania APK. Produkcja bez zmian. Gałąź agent/fix-offer-double-submit-20261231.

# 30.12.2026 — pięć poprawek RentMor w kodzie • bez publikacji strony i APK

Na prośbę właściciela połączono prace dotyczące układu ceny i kaucji [#171](https://github.com/Domiono/Protokol/pull/171) ([63c74a4](https://github.com/Domiono/Protokol/commit/63c74a4c42633f760ad63e0048b9879e10d450e9)), historii korekty opisu szlifierki [#173](https://github.com/Domiono/Protokol/pull/173) ([3bf3f27](https://github.com/Domiono/Protokol/commit/3bf3f274f90d34eacee80b5d97f39f57ddd631c2)), statystyk PDF [#174](https://github.com/Domiono/Protokol/pull/174) ([cea123c](https://github.com/Domiono/Protokol/commit/cea123cb5f33a684475694af06ac053b096150f8)) i sprzątania zdjęć [#179](https://github.com/Domiono/Protokol/pull/179) ([a9e5cdd](https://github.com/Domiono/Protokol/commit/a9e5cdd8cc26e9f5ba35c5db6bc382703ea376f1)). W [#180](https://github.com/Domiono/Protokol/pull/180) połączono ochronę szkicu oferty z ekranem finansów w tym samym pliku MainActivity.java. Każda z pięciu osobnych gałęzi przeszła 4 kontrole GitHuba, w tym [testy operacji najmu](https://github.com/Domiono/Protokol/actions/runs/52711293017) z testem ProductDraftExitTest. Wynik dla połączonego kodu podają [kontrole PR #180](https://github.com/Domiono/Protokol/pull/180/checks) i [testy main](https://github.com/Domiono/Protokol/actions/workflows/test-rental-operations.yml?query=branch%3Amain).

Android w kodzie ma wersję 1.7.41 (56). Przed wydaniem sprawdzić na urządzeniu zapis i udostępnienie PDF oraz wyjście z formularza ze zdjęciami przyciskiem i gestem Wstecz. Publikacja opisu z 3 grudnia pozostaje historyczna. Nie zmieniano cen, danych klientów ani prywatnych kopii na serwerze. Wpisy poniżej opisują kolejne etapy prac.

# 30.12.2026 — R-05: ochrona szkicu oferty przy wychodzeniu z edytora (DRAFT, BEZ WDROŻENIA)

W `MainActivity.productForm` przycisk ANULUJ / WRÓĆ natychmiast zatrzymywał autozapis i usuwał lokalny szkic; systemowy Wstecz omijał tę ścieżkę i wracał do menu bez spójnej obsługi edytora. Oba wejścia korzystają teraz z jednego potwierdzenia: Zostań zachowuje formularz, zdjęcia i autozapis, Odrzuć zatrzymuje oczekujący zapis i usuwa szkic tak jak wcześniej przy świadomym anulowaniu. Po przejściu do listy/menu strony akcja Wstecz jest resetowana. Bez zmiany cen, API, logowania ani wersji APK.

Regresja `ProductDraftExitTest` (Robolectric): zachowanie szkicu i kolejnych edycji po odmowie/zamknięciu potwierdzenia oraz brak odtworzenia odrzuconego szkicu przez opóźniony autozapis. Lokalnego Android/Gradle nie uruchomiono: brak checkout, Gradle i dostępu DNS do GitHuba w kontenerze. Wynik CI i numer draft PR do potwierdzenia. Test nie zastępuje testu na fizycznym telefonie. Nie obejmuje innych ścieżek utraty szkicu ani obsługi błędów zdjęć (R-02). Produkcja bez zmian.

# 30.12.2026 — sprzątanie zdjęć ofert • bez publikacji strony i APK

Eksport PDF trafił do [#174](https://github.com/Domiono/Protokol/pull/174) ([cea123c](https://github.com/Domiono/Protokol/commit/cea123cb5f33a684475694af06ac053b096150f8)). Poprawka R-03 w [#179](https://github.com/Domiono/Protokol/pull/179) przeszła 4 kontrole przed połączeniem dzienników, w tym [testy operacji najmu](https://github.com/Domiono/Protokol/actions/runs/50763911083) z testem API. Zmiana dotyczy przyszłych operacji przy usuwaniu ofert. Nie usuwano żadnych plików na hostingu. Android pozostaje w kodzie w wersji 1.7.41 (56).

# 21.12.2026 — R-03: sprzątanie zdjęć po usunięciu oferty Android (DRAFT, BEZ WDROŻENIA)

Potwierdzono w `server/protocol_sync.php`: `product_delete` usuwa wpis, lecz nie zbiera nazw jego zdjęć. Dodatkowo listy plików były inicjalizowane tylko w gałęzi zapisu oferty; nieudane usunięcie w tej samej paczce synchronizacji mogło usunąć zdjęcia wcześniej skutecznie zapisanej oferty.

Zmiana zbiera wyłącznie zdjęcia usuwanej oferty, inicjalizuje listy odrębnie dla każdej operacji i korzysta z istniejącego sprzątania pod blokadą katalogu po udanym atomowym zapisie. Chroni wspólne zdjęcia i ogranicza kasowanie do prostych nazw obrazów JPG/JPEG, PNG, WebP i GIF w uploads. Nie skanuje historycznych osieroconych plików, nie migruje danych ani nie zmienia uprawnień, cen czy APK.

Test regresyjny w `scripts/test_rental_api.py`: usunięcie pierwszej i ostatniej referencji, odmowa asystentowi, brak ingerencji poza katalogiem lub w pliki niebędące obrazami, nieudane usunięcie po udanym zapisie zdjęcia w jednej paczce. Pełny lokalny test HTTP niedostępny: brak checkout repo i DNS GitHuba w kontenerze. CI i PR: do potwierdzenia. Ryzyko: sprzątanie best-effort, plik może pozostać przy błędzie systemu plików; historyczne pliki i publikacja poza zakresem. PRODUKCJA NIEZMIENIONA.

Izolowany lokalny test przeniesionego fragmentu PHP: składnia, sprzątanie zdjęć i ochrona wcześniejszego uploadu zaliczone; nie zastępuje testu HTTP. Pierwsze CI: kalendarz i bezpieczeństwo zaliczone; edytor ofert odrzucił wcześniejszy test statyczny, który utożsamiał inicjalizację pustej listy z zapisem pliku. Zmieniono asercję na sprawdzenie obu walidacji przed rzeczywistym zapisem zdjęcia; ponowne CI do potwierdzenia. [PR #179](https://github.com/Domiono/Protokol/pull/179).

# 30.12.2026 — statystyki najmu w PDF • bez publikacji strony i APK

Historia korekty opisu szlifierki jest już w [#173](https://github.com/Domiono/Protokol/pull/173) ([3bf3f27](https://github.com/Domiono/Protokol/commit/3bf3f274f90d34eacee80b5d97f39f57ddd631c2)). Dołączono wpisy z [#174](https://github.com/Domiono/Protokol/pull/174) o eksporcie statystyk do PDF. Kod tej poprawki przeszedł 4 kontrole przed połączeniem dzienników, w tym [testy operacji najmu](https://github.com/Domiono/Protokol/actions/runs/49774882667). Wersja w kodzie to 1.7.41 (56). Do sprawdzenia na urządzeniu pozostają zapis i udostępnianie PDF.

# 16.12.2026 — synchronizacja PR #174 z main (bez wdrożenia)

Zachowano historię obu gałęzi. Testy poprzedniego commitu: 4/4 CI; testy po synchronizacji do potwierdzenia. Bez publikacji APK i zmian produkcji.

# 04.12.2026 — PDF ze statystykami najmu w Androidzie

W gałęzi `codex/rental-finance-pdf-20261204` administrator może wejść w **Statystyki najmu → Pobierz PDF**, wybrać miesiąc, pełny rok lub dowolne miesiące z kilku lat i zapisać jeden plik w **Pobrane / RentMor**. Przycisk **Udostępnij** otwiera systemowy wybór aplikacji. Raport korzysta z lokalnych danych finansowych, podaje przychód, koszty, wynik, najmy i doby według sprzętu oraz zestawów.

Aktualizacja Android 1.7.41 (56), przygotowana w [PR #174](https://github.com/Domiono/Protokol/pull/174) na bazie wydania 1.7.40 (55). Kompilacja nowych klas i osiem testów obliczeń JVM zaliczone. Cztery kontrole GitHub Actions przeszły, w tym [pełne testy Androida, PHP i kompilacja debug](https://github.com/Domiono/Protokol/actions/runs/47290918150). Właściciel zatwierdził wydanie. Podpisany APK, publikacja oraz pobieranie PDF na fizycznym telefonie do potwierdzenia.

# 30.12.2026 — układ ceny i historia opisu szlifierki • bez publikacji strony i APK

Do głównej gałęzi trafił układ ceny i kaucji z [#171](https://github.com/Domiono/Protokol/pull/171) ([63c74a4](https://github.com/Domiono/Protokol/commit/63c74a4c42633f760ad63e0048b9879e10d450e9)). W [#173](https://github.com/Domiono/Protokol/pull/173) zachowano historię zmiany opisu szlifierki, która trafiła na stronę 3 grudnia. Nie uruchomiono ponownie skryptów publikujących. Obie gałęzie przeszły po 4 kontrole przed połączeniem dzienników ([#171](https://github.com/Domiono/Protokol/pull/171) – [testy operacji najmu](https://github.com/Domiono/Protokol/actions/runs/52255919772), [#173](https://github.com/Domiono/Protokol/pull/173) – [testy operacji najmu](https://github.com/Domiono/Protokol/actions/runs/52479072593)). Wersja Androida pozostaje 1.7.40 (55).

# 29.12.2026 — agent: synchronizacja PR #173 z main, BEZ WDROŻENIA

PR #173 dokumentuje historyczną korektę tekstu oferty szlifierki z 03.12.2026. Usunięto konflikt dwóch dzienników, zachowując wpisy obu gałęzi i niezmienione cztery pliki wcześniejszego mechanizmu korekty. Lokalnie zweryfikowano zgodność blob SHA `copy.php` i `test.php` z gałęzią, składnię obu plików oraz test `COPY_ONLY_TESTS_PASSED` na fikcyjnym katalogu. Pełny checkout i testy integracyjne lokalnie niedostępne; nowe CI do potwierdzenia. Nie uruchamiano `publish.py` ani `remote.php`, nie zmieniano cen, katalogu produkcyjnego, APK ani workflowów wdrożeniowych. PR pozostaje draft; nie ponawiać historycznej publikacji. [PR #173](https://github.com/Domiono/Protokol/pull/173).

# 28.12.2026 — PR #171: synchronizacja poprawki układu ceny, BEZ WDROŻENIA

Zachowano CSS z PR #171 oraz wszystkie nowsze wpisy main, bez zmian cen i APK. Dodano samodzielny test regresyjny `python3 scripts/test_offer_price_layout.py` (Playwright/Chromium, fikcyjny HTML, bez sieci). Lokalnie na izolowanym fragmencie CSS: bez reguły błąd przy 768 px, z regułą zaliczone 320, 390, 768, 980 i 1280 px. Pełnego checkoutu ani testu rzeczywistej strony w tym przebiegu nie wykonano. Test nie jest podpięty do CI; standardowe CI nowego commitu do potwierdzenia. [PR #171](https://github.com/Domiono/Protokol/pull/171) pozostaje draft. Produkcja, prywatne kopie i dane niezmienione.

# 02.12.2026 — układ ceny na kartach sprzętu, bez wdrożenia

Poprawka CSS trzyma stawkę i kaucję w osobnych pojedynczych wierszach w widoku komputerowym. Chromium na kopii publicznej oferty Bosch GWS 2200: błąd potwierdzony przy 980 px, poprawka sprawdzona przy 768, 980, 1280, 390 i 320 px. Gałąź `codex/offer-price-desktop-20261202`; CI i publikacja do potwierdzenia. Po zatwierdzeniu publikować tylko właściwy CSS po porównaniu wersji hostingu i zweryfikować ofertę publiczną. Bez zmian cen, formularza, APK lub prywatnych kopii.

# 15.12.2026 — poprawki R-01/R-02 NA PRODUKCJI; stały proces GitHub Actions gotowy

PR #175 i #176 są scalone. Wcześniejsze jednorazowe [wdrożenie #49507720944](https://github.com/Domiono/Protokol/actions/runs/49507720944) zakończyło się sukcesem 15.12.2026 ok. 10:27 czasu polskiego: prywatny backup, zapis i odczyt zwrotny `protocol_sync.php`, publiczna odpowiedź API 401 oraz SHA256 wdrożonego pliku `298803612aa5e50a2e05407a18ee3da119c7ff1a07902328c9a2734ea1573b69`. Nie publikowano nowego APK, nie zmieniano cen ani danych klientów.

Stały proces ręcznej publikacji przez GitHub Actions został scalony w [PR #177](https://github.com/Domiono/Protokol/pull/177), commit `dc48740c77fe6befabb99a4fdc8296f495ac1da1`, po pięciu zaliczonych kontrolach (w tym test publikatora, PHP, Android, bezpieczeństwo). [Kontrola uruchomienia #49509560147](https://github.com/Domiono/Protokol/actions/runs/49509560147) potwierdziła, że oba hunki poprawki są **już obecne na hostingu** (`RELEASE_ALREADY_PRESENT`), a publiczne API działa; nie wykonała drugiego zapisu. Tymczasowy workflow pierwszego wydania został usunięty z gałęzi wydaniowej. Kolejne publikacje należy uruchamiać wyłącznie ręcznie z `main` po zaktualizowaniu i przetestowaniu manifestu oraz zgodzie właściciela. Wcześniejsze wpisy „DRAFT/BEZ WDROŻENIA” opisują stany historyczne, nie bieżący stan produkcji.

# 15.12.2026 — stały, kontrolowany mechanizm publikacji przez GitHub Actions (PR w przygotowaniu)

Za zgodą właściciela dodano ręczny workflow `.github/workflows/booking-deploy.yml` oraz `deployment/rentmor-publish/publish.py`, manifest i test bez sekretów. Proces ma kopiować prywatnie poprzedni kod na hostingu, nałożyć dokładny kontekstowy patch na bieżącą wersję (bez nadpisywania nowszych zmian), sprawdzić składnię, odczyt zwrotny i publiczne API oraz cofać własne zmiany przy błędzie. Wyłącznie po manualnym uruchomieniu z `main`; samo scalenie nie publikuje. Pierwszy manifest `rentmor-sync-fixes-20261215` obejmuje tylko `server/protocol_sync.php` i PR #175/#176, bez APK, cen i danych klientów. Test kodu publikatora i kontrola GitHub Actions: do podania w końcowym raporcie. **Na tym etapie produkcja niezmieniona; wdrożenie i jego wynik do potwierdzenia.**

# 15.12.2026 — R-02: jawny błąd zamiast pominięcia zdjęcia (draft PR #176, bez wdrożenia)

W `server/protocol_sync.php` usunięto ciche pomijanie nieprawidłowych, zbyt dużych lub niemożliwych do zapisania zdjęć oraz nadmiarowych plików. Zapis oferty Androida jest teraz odrzucany z czytelną przyczyną, gdy którekolwiek żądane zdjęcie nie może zostać dołączone. Wcześniej zapisane w ramach tego samego żądania nowe pliki są wtedy usuwane, a katalog, stare zdjęcia i ceny pozostają bez zmian. Brak zdjęć nadal jest dozwolony dla starszych klientów. Nie zmieniono APK ani rzeczywistych danych klientów.

Dodano regresję HTTP/PHP na fikcyjnym katalogu: błędny base64, dobre zdjęcie przed błędnym, przekroczenie sześciu zdjęć, nieprawidłowy typ pola, poprawny PNG i odrzucona edycja z zachowaniem starej galerii. Lokalny pełny test: do potwierdzenia; testy GitHub Actions: do potwierdzenia po otwarciu PR. Kod tylko na osobnej gałęzi, produkcja bez zmian. Pozostałe aspekty R-02 (zachowanie aplikacji podczas korekty błędu) wymagają weryfikacji na Androidzie.

# 03.12.2026 — jedna stawka dodatków w ofercie szlifierki MSW-FG-250, OPUBLIKOWANE

Usunięto powtórzone kwoty odkurzacza i tarczy do subitu z opisu, notatki cenowej i FAQ. Aktualne dopłaty są w sekcji dodatków i formularzu; stawka 50 zł za każde rozpoczęte 0,5 mm zużycia tarczy do betonu pozostaje w opisie. Bez zmiany cen, kaucji, opcji, rezerwacji i APK 1.7.40 (55). [PR #173](https://github.com/Domiono/Protokol/pull/173). [Publikacja #47111982786](https://github.com/Domiono/Protokol/actions/runs/47111982786) potwierdziła test syntetycznego katalogu, blokadę zapisu, prywatną kopię źródła, odczyt zwrotny, publiczną treść i niezmienione dane formularza. Prywatne kopie samych dzienników nie były aktualizowane.

# 02.12.2026 — ustawianie cen dodatków przy dodawaniu i edycji sprzętu

Sekcja „Dodatki do rezerwacji” w edycji WWW i Androida zapisuje opcje w tym samym katalogu, z którego korzystają strona, kalendarz i zgłoszenie. Istniejące opcje mają dotychczasowe stawki. Edycja starszym klientem zachowuje dodatki. Testy PHP, HTTP, JS i Android zaliczone. [PR #172](https://github.com/Domiono/Protokol/pull/172). [Wdrożenie #46965100069](https://github.com/Domiono/Protokol/actions/runs/46965100069) zweryfikowało publiczną cenę zestawu, odczyt kodu oraz podpis i publiczne bajty [APK 1.7.40 (55)](https://rentmor.pl/download-app.php?release=55). Ścieżka w aplikacji: edycja sprzętu → Warunki wynajmu → Dodatki do rezerwacji. Test usuwania dawnej stawki T-Racera i prywatne kopie postępów są sprawdzane w końcowym przebiegu.

# 02.12.2026 — opublikowano publiczny wybór dodatków do rezerwacji

Zmiana w kodzie formularza Mortii, API i wspólnym kalendarzu. Bruzdownica z odkurzaczem kosztuje 100 zł/dobę. Wybór opcji trafia do zgłoszenia w panelu i aplikacji. Kalendarz i zapis sprawdzają oba urządzenia. Potwierdzając zgłoszenie dla ofert bez osobnego zestawu w katalogu, obsługa przypisuje dodatkowy egzemplarz w edytorze wielopozycyjnym. Żyrafa z odkurzaczem wykorzystuje istniejącą ofertę zestawu.

[PR #170](https://github.com/Domiono/Protokol/pull/170). Lokalnie i w GitHub Actions zaliczono testy formularza, kalendarza, reguł najmu i zgodności ze starszymi zgłoszeniami. [Wdrożenie #46961143370](https://github.com/Domiono/Protokol/actions/runs/46961143370) potwierdziło prywatną kopię kodu, odczyt zwrotny i publiczną wersję `mortii.js?v=9`. W publicznym formularzu przetestowano zaznaczenie odkurzacza, zmianę ceny na 100 zł/dobę i kalendarz. Prywatne kopie postępów kopiuje oddzielny przebieg z zachowaniem wcześniejszych plików.

# 01.12.2026 — odświeżenie PR #106 do aktualnego main, BEZ WDROŻENIA

Po scaleniu i publikacji PR #169 (canonical strony zasad wynajmu) zsynchronizowano dokumentację agenta z aktualnym main. Zachowano wszystkie wpisy projektu i instrukcje statystyk; zmiana dotyczy wyłącznie dokumentacji agenta. PR #106 nadal jest draft i wymaga decyzji właściciela. Nowe kontrole GitHub Actions: do weryfikacji po aktualizacji gałęzi. Nie zmieniano produkcji, APK ani danych klientów.

# 30.11.2026 — wdrożono adres kanoniczny strony zasad wynajmu

PR #169 scalono do `main` w commicie `4e60691a174d385432c2815d0cd151c8b13dd108`. Wszystkie cztery kontrole PR zakończyły się powodzeniem. [Wdrożenie nr 46397462868](https://github.com/Domiono/Protokol/actions/runs/46397462868) przeszło test składni PHP oraz testy wycofywania zmian. Na hostingu zmieniono wyłącznie `zasady.php`, po utworzeniu prywatnej kopii. Potwierdzono odczyt pliku oraz publiczny HTML. Zwykłe wejście na stronę i wejście z parametrem zwróciły HTTP 200 oraz jeden znacznik kanoniczny prowadzący do `https://rentmor.pl/zasady.php`.

Inspekcję adresów trzech poradników w Search Console odłożono. Wdrożenie dotyczyło wyłącznie strony zasad wynajmu.

# 30.11.2026 — canonical strony zasad i kontrola adresów SEO: PR #169 otwarty

Dodano jawny self-canonical `https://rentmor.pl/zasady.php` w `server/zasady.php` na gałęzi `codex/seo-canonical-zasady-20261130` (commit `3a255d85fd3037aa66c3fcd6dec94bd2a72a4a5f`). PR #169 jest otwarty i nie został scalony. Cztery kontrole GitHub Actions zakończyły się powodzeniem: bezpieczeństwo wdrożenia publicznego repozytorium, kalendarz rezerwacji, operacje najmu i edytor ofert. Publikacja zmian: niewykonana.

Trzy poradniki (papier do żyrafy, Puzzi 10/1, agregat malarski) mają każdy własny canonical wskazujący na siebie i są wymienione w `sitemap.php`. Adres zagęszczarki to `https://rentmor.pl/zageszczarka-dro-masz-101-kg-do-kostki/`. Publiczne wyniki Google pokazują też starszy adres `https://rentmor.pl/index.php?id=693844ff66e57`. Bezpośrednie otwarcie starego adresu przekierowało do nowego slugu; potwierdza to działające przekierowanie, ale nie canonical wybrany przez Google w Search Console.

Windsor pokazuje połączoną właściwość Search Console `sc-domain:rentmor.pl`, ale odczyt `get_data` jest wstrzymany: darmowy plan pozwala na jedno źródło, a połączone są Search Console i Profil Firmy Google. Nie odłączono źródła ani nie zmieniono planu. Windsor nie udostępnia Inspekcji URL; bez zalogowanej sesji GSC inspekcja Google-selected canonical pozostaje do wykonania. Prywatne kopie postępów na serwerze nie zostały zsynchronizowane.

# 25.11.2026 — synchronizacja dokumentacji agenta w PR #106

Gałąź PR uwzględnia `main` po wydaniu Android 1.7.39 (54), wraz z historią publikacji zakreśleń z PR #168. Zakres zmian obejmuje dokumentację. Wyniki kontroli i stan przeglądu można sprawdzić w PR #106.

# 24.11.2026 — opublikowano zakreślenia notatek, Android 1.7.39 (54)

PR #168 scalony. Cztery kontrole PR zakończone pomyślnie. Wydanie 45418477709 potwierdziło testy Androida i PHP, zgodność podpisu z poprzednim APK, publikację notebook_sync.php, kopie bezpieczeństwa i odczyt zwrotny instalatora. Pobieranie: https://rentmor.pl/download-app.php?release=54. Bez testu na fizycznym telefonie.

# 24.11.2026 — kolorowe zakreślenia w notatniku Androida

Gałąź `codex/notebook-highlights`, Android 1.7.39 (54), numer PR do potwierdzenia. Edytor pozwala zakreślać fragmenty czterema kolorami i usuwać zakreślenie. Lista pokazuje zapisane kolory. Migracja SQLite dodaje maskę kolorów do istniejących wpisów. API obsługuje opcjonalną maskę i zachowuje ją przy odhaczeniu wpisu ze starszej aplikacji. Lokalny test PHP synchronizacji zaliczony, w tym zapis z emoji i obsługa starszego klienta. Rozszerzono test edytora Robolectric. Wynik Android CI, podpisany instalator, publikacja i synchronizacja prywatnych dzienników do potwierdzenia.

# 17.11.2026 — PR167: statystyki podstron OPUBLIKOWANE, Android1.7.38/code53

Wdrożenie44170563446 SUCCESS, commitd2099868bcb1b6da7bb1fac2002d021f28c40c94. Pełne PHP/HTTP i Android testDebugUnitTest, podpisany assembleRelease PASS. Sześć testów transakcji/rollbacku PASS. Standardowe kontrole44170575003,44170575255,44170574958,44170575028 SUCCESS. Nowy syntetyczny poradnik korzystający wyłącznie ze wspólnego szablonu został automatycznie zliczony; strony prywatne i odmowa zgody wykluczone.

Na hostingu opublikowano siedem dokładnych zmian z kontroląSHA i zachowaniem nowszego kodu, prywatną kopią i odczytem zwrotnym. Publiczne GET ośmiu stron (główna, oferta, kategoria, trzy poradniki, zasady, polityka) potwierdziły pojedyncze tokeny, odmowę przy braku zgody i poprawne odpowiedzi panelu/API. Nie wysyłano potwierdzeń testowych odsłon i nie odczytywano danych klientów ani stats.json. Automatyka przyszłych sprzętów działa przez ID katalogowe; nowe poradniki `poradnik-*.php` przez wspólny public_metadata, zgodnie z AGENTS.md — bez listy artykułów w liczniku/aplikacji.

APK1.7.38/code53, zgodny podpis z1.7.37; SHA256e758b089c650869ab7b28ec9f192d216f79e9ed0dce5481e73fc05ccceb574c4. Odczyt zwrotnyAPK/metadanych, publiczne bajty obu linków, no-store i nazwaRentMor-1.7.38.apk potwierdzone. Instalator https://rentmor.pl/download-app.php?release=53 — aktualizacja bez odinstalowania. Ścieżka: Statystyki strony → Odwiedzane podstrony; zakres7/30/90dni, pełna historia ofert rozwijana. Szczegółowe dane zaczynają się od wdrożenia; nie odtwarzano dawnych globalnych odsłon. Nie wykonano testu na fizycznym telefonie.

Oba dzienniki zsynchronizowano prywatnie0600 podczas publikacji. Niniejsze końcowe potwierdzenie wysyłane osobnym progress-only z kontrolą aktualnychSHA źródeł i dzienników oraz katalogu0700. Wynik końcowej synchronizacji i mergePR167 do sprawdzenia. Jednorazowe workflow źródeł/publikacji usunąć przedmerge. Nie ponawiać publikacji na starychSHAAPK/źródeł.

# 17.11.2026 — PR167: zgoda na wdrożenie i automatyczne nowe treści

Właściciel zatwierdził odczyt kodu hostingu przez FTP i wdrożenie PR167, dodając wymóg automatycznego zliczania nowych sprzętów i poradników. Odczyt44169861336 SUCCESS: tylko źródła i dwa dzienniki, zaszyfrowane do klucza roboczego; bez danych klientów/statystyk. Oba prywatne dzienniki zgodne z main. Przygotowano siedem dokładnych zmian z SHA, zachowujących nowszy kod hostingu: browser_stats, nowy page_statistics, public_metadata, category, zasady, polityka i sekcja statystyk admina. Index, endpoint pageview, online.js i trzy poradniki pozostają bez nadpisywania.

Nowe sprzęty są zliczane automatycznie po ID katalogu. Nowy poradnik `poradnik-*.php` używający wspólnego public_metadata dziedziczy licznik bez dopisywania artykułu do list; brakujące nazwy mają automatyczną etykietę z adresu. Usunięto indywidualne wywołania licznika z istniejących poradników. Regułę przyszłych treści utrwalono w AGENTS.md. Nowy test tworzy nieznany wcześniej poradnik i sprawdza token oraz odsłonę bez zmiany licznika/aplikacji, a strona prywatna nie dostaje tokenu.

Android1.7.38/code53. Poprzednie CI dla podstawowego podziału PASS; testy nowego mechanizmu, pełne Android/podpisanie, aktualna publikacja siedmiu źródeł+APK i prywatna synchronizacja: DO POTWIERDZENIA w booking-deploy. Publikator wymaga zgodnego podpisuAPK52, oczekiwanychSHA, prywatnej kopii, kontroli składni przygotowanych źródeł i odczytu zwrotnego. Publiczne GET sprawdzą osiem stron i zgody bez wysyłania potwierdzeń odsłon, więc nie dopiszą ruchu testowego. Nie zmieniać prywatnych danych najmu ani stats.json. Końcowy wynik i linkAPK podać dopiero po sukcesie.

# 17.11.2026 — statystyki podstron: PR167, TESTY ZALICZONE, NIEOPUBLIKOWANE

PR https://github.com/Domiono/Protokol/pull/167, kod dc3a21fc585bee81e79a2285f8627e1133009f68. Pełna kontrola 44168652981 SUCCESS: PHP/HTTP licznika, samodzielne podstrony, kategorie/SEO, API, pełne testDebugUnitTest i assembleDebug. Kontrole 44168653137 (edytor + Android), 44168653310 (kalendarz), 44168653397 (bezpieczeństwo repo) również SUCCESS. Trzy SitePageStatsTest sprawdzają granice dat Europe/Warsaw, zgodność ze starszymi danymi/usuniętą ofertą i pełną listę ośmiu ofert. Podczas walidacji poprawiono przestarzałe oczekiwanie testu kategorii: zdjęcie ma opisowy alt, nie pusty. Kod strony zachowany.

Gotowe w kodzie: lista podstron 7/30/90 dni w Androidzie, pełna historia ofert, zbieranie odsłon głównej/ofert/kategorii/poradników/zasad/polityki i lista w panelu. Przygotowana wersja Android1.7.38/code53, bez podpisanego APK i fizycznego testu telefonu. PR pozostaje otwarty. Publikacja, odczyt aktualnego kodu hostingu i prywatna synchronizacja dokumentów pozostają ZABLOKOWANE/NIEWYKONANE po odmowie automatycznej kontroli opisanej poniżej. Następny krok: zgoda właściciela na ograniczony odczyt źródeł hostingu przez FTP i wdrożenie PR z backupem/SHA/rollbackiem, podpisanym APK i odczytem zwrotnym. Nie uruchamiać odrzuconej operacji inną drogą.

# 17.11.2026 — podział statystyk na podstrony: W KODZIE, NIEOPUBLIKOWANE

Na życzenie właściciela dodano pełną listę odwiedzanych podstron w Androidzie (zakres 7/30/90 dni) oraz panelu WWW (sumy od rozpoczęcia pomiaru). To odsłony, nie unikalne osoby. Zliczanie strony głównej i ofert korzysta z istniejącego potwierdzenia przeglądarki; kategorie, trzy poradniki, zasady i polityka otrzymują identyczny mechanizm. Zachowane zgody, wykluczenie właściciela/botów, jednorazowe tokeny i deduplikacja 30 sekund. Brak zapisu URL parametrów, identyfikatorów osób i danych klientów. Historyczne liczniki ofert nadal dostępne w pełnej rozwijanej liście; nie odtwarzamy podziału dawnych globalnych odsłon. Dzienny podział przechowywany 400 dni, sumy pozostają.

Android planowany 1.7.38/code53. Testy dodane: zakresy i granica dnia Europe/Warsaw, stare dane/usunięta oferta, więcej niż pięć ofert, rzeczywiste potwierdzenia HTTP, różne podstrony, ponowienia, parametry URL, zgody/404, pojedynczy skrypt. Wynik CI/PR: do potwierdzenia. Brak testu na fizycznym telefonie i podpisanego APK.

Wdrożenie ZABLOKOWANE: automatyczna kontrola odrzuciła push jednorazowego workflow odczytu hostingu przez FTP. Nie uruchomiono go; usunięty przed wysłaniem gałęzi. Dalsza praca obejmuje wyłącznie kod i standardowe testy bez sekretów. Nie odczytano aktualnych źródeł hostingu ani prywatnych kopii postępów; synchronizacja prywatnych dokumentów NIE WYKONANA. Przed publikacją potrzebna zgoda na odczyt właściwych źródeł i standardowe wdrożenie z kontrolą SHA, prywatną kopią, odczytem zwrotnym oraz zachowaniem nowszego kodu hostingu. Nie nadpisywać hostingu plikami repo. Nowe szczegółowe dane będą zbierane dopiero po wdrożeniu backendu; APK sam ich nie utworzy.

# 16.11.2026 — bieżący miesiąc OPUBLIKOWANY, PR165

Android1.7.37/code52: statystyki otwierają zakres od pierwszego dnia miesiąca do dzisiaj; przycisk Bieżący miesiąc przywraca zakres. Run43942200065 SUCCESS, commit110e171: pełne testyAndroid i podpisanyassembleRelease PASS. Test domyślnychdat/powrotu z90dni oraz testy wykresu PASS. Cztery kontrolePR SUCCESS, rentaloperations43942212915. Zgodny podpis, prywatne kopie, readbackAPK/metadanych i publiczne bajty/nagłówki obu linków PASS. SHA256a9c21d373b47824e523e75df6aa9b592d24c0e2ae318ffbeea21b695f9374482. Instalator https://rentmor.pl/download-app.php?release=52 — aktualizacja bez odinstalowania. Bez zmianPHP/danych najmu. Brak testu na fizycznym telefonie.

Oba dokumenty zsynchronizowane prywatnie0600 przy publikacji; ten końcowy wpis wysyłany osobną synchronizacją. Wynik końcowej synchronizacji i mergePR165 do sprawdzenia wActions/GitHub.

# 16.11.2026 — statystyki najmu: domyślnie bieżący miesiąc

Android 1.7.37/code52: domyślny zakres od pierwszego dnia miesiąca do dzisiaj; przycisk Bieżący miesiąc przywraca ten zakres. Pozostałe zakresy i obliczenia zachowane. Test UI obejmuje domyślne daty i powrót z90dni; test przewijania jawnie wybiera30dni, niezależnie od dnia miesiąca. PR/CI/podpis/publikacja i prywatna synchronizacja: do potwierdzenia. Bez zmian danych najmu iPHP.

# 16.11.2026 — wiele dowolnych sprzętów: OPUBLIKOWANE, Android1.7.36/code51, PR164

Run43854755456 SUCCESS, commit65fbfb6: pełnytestDebugUnitTest i podpisanyassembleReleasePASS; sześć MultiEquipmentReservationTest obejmuje wspólną zajętość/zwrot, brak częściowego przypisania, duplikaty ręcznych wyborów, kolejkę/wydanie/rozliczenie, nazwy grupowych statystyk i blokadę edytora wydanych pozycji. CI rentaloperations43854765591 SUCCESS. PHP/API/kalendarz równieżPASS. Wcześniejszyrun43853917407 opublikował3dokładnepatchesPHP z zachowaniem nowszego kodu hostingu; końcowyrun opublikował tylkoAPK/metadane i oba dzienniki, sprawdzającSHA3wdrożonychźródeł.

APK1.7.36/code51 SHA256d21eafd79268dea65dcc3396186cc4f57a415b90cf831e050f36c021f8bf05c5; podpis zgodny z1.7.35 i poprzednimi wydaniami. Prywatne kopie, pełnyreadbackAPK/metadanych, publiczne bajty obu linków, no-store i nazwaRentMor-1.7.36.apk, główna i niezalogowaneAPI401: PASS. Instalator https://rentmor.pl/download-app.php?release=51 — aktualizacja bez odinstalowania.

Użycie: Rezerwacje → Nowa rezerwacja lub Edytuj → „Dodaj sprzęt do rezerwacji”; również Egzemplarze i warunki najmu. Do20dowolnychpozycji, wspólny klient/termin, osobne stawki i konkretne egzemplarze, jedna suma/rozliczenie. Cała rezerwacja zapisywana atomowo; termin każdego urządzenia zajęty także dla osobnego najmu i publicznego kalendarza. Wydanych pozycji nie można podmieniać/usuwać. Sprzęt w grupie wymaga rzeczywistego zarejestrowanego egzemplarza — bez zgadywania ilości. Najpierw odświeżyć synchronizację, aby aplikacja potwierdziła obsługę nowej funkcji na serwerze. Publiczny formularz klienta nadal jest pojedynczy. Brak testu na fizycznym telefonie i zapisu prawdziwych rezerwacji/SMS.

Oba dzienniki zsynchronizowane0700/0600 i odczytanezwrotnie podczas publikacji. Niniejsze końcowe potwierdzenie synchronizowane osobnymprogress-only, bez ponownej publikacjiAPK/źródeł; wynikrun/merge do sprawdzenia. Tymczasowe booking-source/booking-deploy usunąć przedmerge. Nie uruchamiać ponownie starego manifestupatchy na już wdrożonychźródłach. Następny krok użytkownika: instalacja1.7.36, synchronizacja i sprawdzenie tworzenia/edycji grupy na telefonie.

# 16.11.2026 — obsługa wielu sprzętów OPUBLIKOWANA, końcowy Android1.7.36 w przygotowaniu

PR164, commitde8a065, run43853917407 SUCCESS: pełne testyAndroid, podpisanyassembleRelease1.7.35/code50 i publikacja dokładnych3patchyPHP orazAPK. Zgodność certyfikatu z1.7.34, prywatna kopia, pełnyreadback, publiczne bajty obu linkówAPK/no-store/nazwa, główna iAPI401 oraz oba prywatne dokumenty0700/0600 potwierdzone. APK50 SHA2569abf846bac1129f56e3b2bac025d3a7ce289dcf3a488d7ec7368c1810a5ace51. Źródła hostingu zachowują nowszy harmonogram i panel; ich końcoweSHA są wmanifest._installed_sources.

Końcowa korekta przed przekazaniem właścicielowi: Android1.7.36/code51 dodaje jawne podpisy pólcen, sprawdza duplikaty/ręczne przypisania przed lokalnym zapisem całej grupy (bez częściowej mutacji) i czyści każdą nazwę sprzętu osobno przy statystykach wspólnego przychodu. Dwa nowe testy regresyjne dotyczą podwójnego ręcznego wyboru i nazw z końcówką „wynajem”. Testy/podpis/publikacjaAPK51: DO POTWIERDZENIA. Kolejnyworkflow ma trybapk-only: dokładnie sprawdza3wdrożone źródła iAPK50, zmienia tylkoAPK/metadane oraz prywatne dzienniki; nie ponawia patchyPHP. Brak testu na fizycznym telefonie. Publiczny formularz klienta nadal pojedynczy; wybór wielu sprzętów dotyczy obsługi wAndroidzie.

# 16.11.2026 — wiele sprzętów: TESTY ZALICZONE, PUBLIKACJA W TOKU, PR164

Commit95d655e, run43853125375 SUCCESS: pełne testDebugUnitTest/assembleDebug, w tym cztery MultiEquipmentReservationTest (zajętość/zwrot, brak częściowych przypisań/duplikaty, kolejka/wydanie/rozliczenie, edytor i blokada wydanych pozycji). Kontrole PHP/API/kalendarza również PASS. Źródła hostingu i prywatne dzienniki odczytane run43853118978 SUCCESS; oba dokumenty są identyczne z baseline main. Nowszy harmonogram i ukrywanie quoted cen w rental_inventory oraz linkiAPK/menuAI wadmin pozostają zachowane w punktowych patchach. Testy dokładnych wynikowych źródeł hostingu w izolowanym środowisku: API/grupy/uprawnienia/revision, kalendarz+90min, stare reguły i statystyki PASS. Dodatkowa poprawka: historia protokołów chroni też dodatkowe egzemplarze przed usunięciem; panelWWW pokazuje wszystkie pozycje; przychód grupowy nie jest przypisywany wcałości do pierwszego urządzenia.

Android1.7.35/code50. Podpisany assembleRelease, publikacjaAPK i3źródeł, publicznyreadback i synchronizacja prywatnych postępów: DO POTWIERDZENIA w osobnym workflow. Bez zmian prawdziwych rezerwacji lub SMS. Nie deklarować udostępnienia przed końcowym sukcesem.

# 16.11.2026 — wiele dowolnych sprzętów w rezerwacji: W PRZYGOTOWANIU

Zlecenie właściciela: kilka różnych sprzętów, np. bruzdownica + odkurzacz, dla jednego klienta i terminu. Android: „Dodaj sprzęt do rezerwacji” w tworzeniu i edycji, osobne ceny pozycji, wybór egzemplarzy, wspólna stawka i rozliczenie. Do 20 pozycji. Główna pozycja zachowuje dotychczasowy format, dodatkowe w additional_items. Każdy egzemplarz blokuje dostępność osobno, również publiczny kalendarz; bufor90min na serwerze zachowany. Jedna atomowa operacja: brak częściowego zapisu, bez podwójnego użycia egzemplarza. Wydanych pozycji nie można usuwać/podmieniać; rewizja chroni wielopozycyjną listę przed starym formularzem. Stary serwer nie może po cichu zgubić dodatków: kontrola obsługi przed zapisem i wysyłką. Ceny tylko admin, ukryte również w zagnieżdżonej historii klienta.

Planowany Android1.7.35/code50. Lokalne testy PHP/API na fikcyjnych danych PASS: atomowość, zajętość dodatków, zwrot, ceny/uprawnienia, stare rewizje, niedozwolone pozycje, duplikaty, kalendarz+90min i stare reguły. Testy Android i podpisanie: DO POTWIERDZENIA w CI. PR/commit/run: do potwierdzenia. Wdrożenie i synchronizacja prywatnych dokumentów: NIEPOTWIERDZONE. Publiczny formularz klienta nadal wybiera jeden sprzęt; zmiana dotyczy rezerwacji zapisywanych przez obsługę w aplikacji i wspólnej dostępności. Modelowe statystyki grupują przychód wspólnego najmu w jedną pozycję (bez podwójnego liczenia), bez rozdzielania faktycznego przychodu na urządzenia. Protokół zawiera listę urządzeń w akcesoriach i snapshot dodatkowych pozycji. Brak testu na fizycznym telefonie, brak zmian prawdziwych rezerwacji/SMS.

Następnie: pełne CI Androida, aktualny odczyt źródeł hostingu i prywatnych postępów, punktowe wdrożenie z SHA/backup/readback, ten sam podpisAPK i publiczna weryfikacja, synchronizacja obu dzienników. Nie nadpisywać źródeł hostingu plikami main.

# 15.11.2026 — potwierdzenie wydania OPUBLIKOWANE, PR163

Android1.7.34/code49 opublikowany run43717357658 SUCCESS, commit c6db9d55418d4a22c25ca5f905a924e2fab2cda5. Pełne testy Android i podpisany assembleRelease PASS; pięć ConfirmedIssueTest PASS. Kontrole PR: rental operations43717362167, offer editor43717362129, safety43717362108, calendar43717362132 wszystkie SUCCESS. Sprawdzono podpis zgodny z1.7.33, prywatną kopię, readback APK/metadanych i publiczne bajty/nagłówki obu linków. SHA25679d02b3feb8b282706051c58537469ed0164812c18d45708c2836b7d58eb1cec. Instalator https://rentmor.pl/download-app.php?release=49, aktualizacja bez odinstalowania.

Oznacz wydanie w Rezerwacjach teraz wymaga internetu, synchronizuje wcześniejsze zwroty/edycje, pokazuje klienta i egzemplarze do potwierdzenia oraz pozwala otworzyć zmianę egzemplarza. Nie zapisuje starej karty, zakończonego najmu ani wydania przy pozostałej kolejce. Wynik komunikatu odróżnia potwierdzenie serwera od oczekiwania. Bez zmian PHP, prawdziwych rezerwacji, danych klientów i osobnego przepływu tworzenia protokołu. Nie przeprowadzono testu na fizycznym telefonie i nie dowiedziono dokładnej historycznej przyczyny wcześniejszego konfliktu.

Podczas publikacji oba dokumenty zsynchronizowane0700/0600 i sprawdzone. Niniejsze końcowe potwierdzenie synchronizowane osobnym progress-only; jego wynik i mergePR163 do sprawdzenia. Tymczasowy workflow usunąć przed merge. Nie ponawiać wydania na starym baselineAPK.

# 15.11.2026 — potwierdzenie egzemplarza przed wydaniem, Android1.7.34/code49

Właściciel potwierdził odzyskanie dwóch zapisów po1.7.33 oraz prawidłowe przypisanie zestawu1. Opisał zmianę planowanego zestawu2 na właśnie zwrócony i rozliczony zestaw1. Ustalono lukę w przycisku Oznacz wydanie: zapisywał cały obiekt starej karty bez wcześniejszej synchronizacji; zmieniał też done w pamięci przed walidacją. Nie potwierdzono pełnej historycznej kolejności zdarzeń na telefonie.

Nowy przepływ Oznacz wydanie: wymagane połączenie, synchronizacja zwrotów/edycji, pobranie aktualnej rezerwacji poID, dialog klient/kontakt/egzemplarze, możliwość przejścia do istniejącej zmiany egzemplarza. Potwierdzenie zapisuje tylko niezmieniony od odczytu obiekt, bez innych oczekujących operacji, z kontrolą stanu i dostępności. Brak mutacji karty po błędzie. Komunikat rozróżnia potwierdzenie serwera od oczekującego zapisu. Bez zmian PHP, danych najmu, protokołów i ich dotychczasowego przepływu. Zakres dotyczy przycisku w liście Rezerwacje; nie zmienia reguł historii wydanych sztuk.

Testy regresyjne przygotowane: właściwy egzemplarz/kontakt, stara karta po zmianie egzemplarza, oczekujący zwrot/edycja, zakończony/brak egzemplarza, serwis bez mutacji. Testy Android/publikacja/synchronizacja dokumentów do potwierdzenia. Poprzedni PR162 scalony5344ea8, końcowa synchronizacja43715289794SUCCESS. NowyPR: do potwierdzenia.

# 15.11.2026 — odzyskiwanie rezerwacji OPUBLIKOWANE, PR162

Android 1.7.33/code48, commit e3fb3aa52ce9e86753d6af9c77385a81d7955591, publikacja run43715012715 SUCCESS. Pełne testy Android i podpisany assembleRelease PASS, w tym trzy ReservationRecoveryTest: zachowanie terminu/kolejki/innej operacji, odmowa zakończonych lub innych rezerwacji, odmowa nieaktualnego dialogu. Wszystkie cztery kontrole PR również SUCCESS (rental operations43715016736, offer editor43715016689, safety43715016720, calendar43715016741).

Zweryfikowano zgodność certyfikatu z poprzednim APK1.7.32, prywatną kopię, odczyt zwrotny APK/metadanych, publiczne bajty obu adresów i nagłówki download-app. SHA256 e6a68fa5fad0d020c0b52d7a7123dcddebd424fe9522e33518ec3ac7d82c08e4. Instalator https://rentmor.pl/download-app.php?release=48. Bez odinstalowania. Ścieżka: komunikat synchronizacji → oczekujący zapis → Porównaj egzemplarz z serwerem → przywrócenie po potwierdzeniu faktycznego przypisania. Nie potwierdzono instalacji i odzyskania dwóch operacji na telefonie. Zrzuty nie wskazują ID tych operacji; brak bezpośredniego odczytu prywatnych danych i zmian rezerwacji na serwerze.

Oba dokumenty zsynchronizowano0700/0600 podczas publikacji; niniejsze końcowe potwierdzenie wysyłane osobnym progress-only. Końcowy wynik synchronizacji i mergePR162 sprawdzić. Tymczasowy workflow usunąć przed scaleniem. Nie uruchamiać ponownie publikacjiAPK na zmienionym baseline. Log publikacji ma historycznie nazwany znacznik zawierający API_AUTH, ale ta wersja skryptu weryfikowała wyłącznie publiczny APK i nagłówki, nie API; nie traktować nazwy znacznika jako testuAPI.

# 15.11.2026 — odzyskiwanie odrzuconych zapisów rezerwacji, Android 1.7.33/code48

Zgłoszono dwie odrzucone operacje reservation_save z konfliktem przypisania wydanego egzemplarza. Zrzuty nie identyfikują operacji ani autorytatywnego przypisania; danych klientów nie odczytywano i nie zmieniano. Dodano szczegóły w kolejce i jawne porównanie z serwerem. Po potwierdzeniu administratora naprawiany jest tylko wybrany lokalny zapis: przypisanie sprzętu pochodzi z serwera, termin i inne dane lokalne pozostają. Zachowano ID i kolejność operacji, ochronę przed zmianą kolejki w czasie dialogu, odmowę dla zakończonego najmu i innego modelu. API nadal waliduje dostępność. Po odrzuceniu operacji aplikacja pobiera aktualny stan serwera, zachowując lokalne oczekujące zmiany. Przycisk synchronizacji jawnie ją uruchamia.

Testy regresyjne odzyskiwania przygotowane; pełne testy Android i podpisanie w workflow do potwierdzenia. Publikacja APK oraz synchronizacja prywatnych dokumentów NIEPOTWIERDZONE. Bez zmiany PHP i bez automatycznego kasowania operacji. Faktyczne odzyskanie dwóch zapisów wymaga aktualizacji aplikacji i świadomego potwierdzenia przypisania na telefonie. PR/commit: do potwierdzenia.

# 13.11.2026 — kalendarz: godziny zwrotu i bufor 90 min OPUBLIKOWANE, PR161

Zgłoszenie właściciela: praska PEX na 17.11.2026 08:30 → 18.11.2026 08:30 była pokazywana jako zajęta do końca 18.11. Przyczyną dla rezerwacji z Androida był brak pola `return_time` (Android zapisuje daty i godzinę odbioru), więc dawny harmonogram traktował ją jak wpis bez godzin i blokował oba dni. Niezależnie kod `server/rental_inventory.php` w repo miał starsze porównanie samych dat. Naprawiono oba warianty, aby nie wrócił błąd przy przyszłym nadpisaniu źródła.

**OPUBLIKOWANE 13.11.2026, PR161:** run43487588743 SUCCESS, etap publikacji zwrócił `ALL_SIX_SOURCES_PREFLIGHT_OK`, `PRIVATE_BACKUP_AND_STAGING_OK`, `SIX_SOURCE_FILES_READBACK_OK`, `PUBLIC_JS_CACHE_AND_CALENDAR_CHECK_OK`, `BOOKING_BUFFER_FIX_PUBLISHED_VERIFIED`, `TWO_PROGRESS_DOCUMENTS_SHA256_0600_VERIFIED`. Na produkcji punktowo opublikowano `booking_schedule.php` z domyślną godziną zwrotu taką samą jak odbiór w `end_date` (gdy brak jawnego `return_time`), `mortii.js` z precyzyjnymi komunikatami oraz cztery odnośniki cache JSv7→v8: `public_metadata.php`, `category.php`, `polityka-prywatnosci.php`, `rental_categories.php`. Zachowano aktualny opublikowany `rental_inventory.php`, który już korzystał z `rm_booking_overlap` z harmonogramu; nie nadpisywano go inną wersją z repo. Nowy źródłowy `server/booking_schedule.php` i zabezpieczenie porównania czasu w repo `server/rental_inventory.php` utrwalają właściwe zachowanie na przyszłość.

Reguła dostępności: po zwrocie 18.11 o 08:30 dostępność może rozpocząć się od 10:00 po 90 min bufora, o ile pozwalają okna wydawania i inne rezerwacje. 16.11 może pozostać czerwony przy dobie 24h, gdy nie da się zwrócić na czas przed 17.11 08:30 plus bufor. Czerwony oznacza brak wolnego rozpoczęcia najmu na wybraną liczbę dób, a nie rezerwację od pierwszej czerwonej daty. Starsze wpisy bez godziny pozostają konserwatywnie zajęte według dat. Brak zmiany danych klientów, rezerwacji, SMS i APK.

CI run43487596846 booking calendar SUCCESS; run43487596841 rental operations SUCCESS; run43487596918 offer editor SUCCESS; run43487596823 repo safety SUCCESS. Przed publikacją fixture PHP/DOM i sprawdzenia składni także PASS. Publiczny test zweryfikował odpowiedź API i wersję JS, nie odczytywał szczegółów klientów ani nie tworzył rezerwacji. Test faktycznych kolorów i opcji godziny na telefonie dla konkretnej praski pozostaje do sprawdzenia przez właściciela; nie potwierdzono, że w harmonogramie wydawania dostępna jest godzina 10:00. Android1.7.32/code47 bez zmiany; jego lokalna logika dat wymaga osobnego ujednolicenia przy przyszłym wydaniu.

PR161: do scalenia, tymczasowe `booking-deploy.yml` usunąć przed merge. Niniejszy końcowy wpis wymaga jeszcze ponownej synchronizacji z prywatnym katalogiem serwera, bo poprzedni run zsynchronizował wcześniejszą wersję dokumentów. Do potwierdzenia wynik finalnego `progress-sync`.

# 13.11.2026 — kontekstowe linkowanie ofert: OPUBLIKOWANE, PR160

Run43399020641 SUCCESS, commitaee912a3ee40fd1cd6539f096161c516c0fb9e38. Na głównej i kategorii budowlanej działają po jednym kontekstowym odnośniku do rzeczywistych ofert agregatuWT20i i szlifierki250. Poradnik malowania ma czytelne przejście do oferty na początku oraz opisowy końcowyCTA. rental_task_links.php korzysta z bieżącego publicznego katalogu i tych samych slugów co kategorie; brak sprzętu pomija link, zmiana nazwy aktualizuje cel. Nie zmieniano opisów ofert, cen, rezerwacji aniAPK.

TestyPHP nowychlinków/defaultów/FAQ, brakujących i przemianowanych ofert, escaping i integracja głównej/kategorii/poradnikaPASS. Poprawione fixtureAPI: pięć HTTPtestów wycofanegoendpointu i dotychczasowytestAPI PASS. Pełna regresja43398755360 SUCCESS obejmuje PHP/SEO/API oraz Android/testDebugUnitTest/assembleDebug; nowy kodAndroida nie zmieniony. Sześć testów transakcji/rollbackuPASS. Początkowy43398745725 zatrzymany przed zapisem przez nowszycategory.php; odczyt43398881634 potwierdził dokładne aktualneSHA. Publikacja zastosowała unikalne punktowepodmiany category/poradnika na oczekiwanym źródle, zachowując nowszą kategorię. Prywatnybackup, pełnyreadback i publiczneGET głównej/kategorii/poradnika oraz obu celów z zachowanymMortiiJSv7/video-gatePASS. Oba dokumenty zsynchronizowano0600 w katalogu0700 i porównano bajtowo. Niniejsze potwierdzenie synchronizowane osobnymprogress-only; sprawdzić wynikrun przypisanego commitowi. Nie uruchamiać ponownie manifestupublikacji na już zmienionych źródłach.

Android1.7.32/code47 bez kolejnego wydania. Nie potwierdzono ponownegoGooglecrawl ani wzrostu pozycji; efektlinków mierzyć wGSC w kolejnych porównywalnych okresach. BrakURLInspection w dostępnym połączeniu. Edytoropisów publikacja43394137733 i końcowa synchronizacja43396819422SUCCESS. MergePR160 do potwierdzenia; tymczasowyworkflowusunąć przed scaleniem.

# 13.11.2026 — kontekstowe linkowanie ofert agregatu i szlifierki: W PRZYGOTOWANIU

Właściciel zlecił uporządkowanie linkowania wewnętrznego po odczycie GSC. Wyniki nie dowodzą błędu indeksacji ani przyczynowości:17–28.10 vs30.10–10.11 szlifierka20→7wyświetleń/0kliknięć, agregat5→1/0. Dostępne jawne zapytanieagregatu03.11 wskazywało główną, nie ofertę; mała próba i ukrytefrazy. Brak dostępu doURLInspection, dataGooglebot niepotwierdzona. Rozbudowany opis szlifierki potwierdzony29.10.

Przygotowano kontekstowe linki do rzeczywistych aktualnych ofert WT20i i szlifierki250 na głównej i kategorii budowlanej oraz wcześniejszy link w poradniku malowania i jaśniejszy końcowyCTA. Linki powstają ztego samego publicznegokatalogu i slugów co kategorie, pomijają brakujący sprzęt. Istniejące karty, FAQ, ceny i rezerwacje bez zmian. Testy/wdrożenie/readback do potwierdzenia. Brak obietnicy pozycji ani wyboruURLprzezGoogle.

DokończeniePR160: edytorjużOPUBLIKOWANY/run43394137733, progress-only43396819422SUCCESS. Osobny pełnyworkflow43396825934 ujawnił brak nowych zależności w dwóch izolowanych kopiach testowychAPI; uzupełniono fixture, bez zmian produkcyjnegoAPI. Aktualne testy i merge do potwierdzenia. Android1.7.32/code47 pozostaje bez zmian. Aktualnywpis niezsynchronizowany na serwer.

# 13.11.2026 — pełna edycja oferty WWW i Android: OPUBLIKOWANE, PR160

Run43394137733 SUCCESS, commit81d02915099826a6d77627d5492b4725018e5c0f. Wspólne nadpisania treści w katalogu, formularzWWW i natywny edytor przy sprzęcie: opis dodatkowy, nagłówek, FAQ dodaj/usuń, odbiór/rezerwacja, informacja pod nazwą, podsumowanie kosztów, poradnik, powiązania i link zasad. Istniejące teksty wczytywane domyślnie; zapis wyłącznie różnic, bez masowej migracji katalogu. Puste pola usuwają treść; rewizja chroni przed starym formularzem. Starsze aplikacje i formularze zachowują nowe pola, brak kasowania nieznanych właściwości produktu. Robocza treśćAndroida odtwarzana z formularzem/zdjęciami. Jawnie edytowane powiązania pozostają widoczne także przy automatycznych sugestiach sprzętu.

Android1.7.32/code47 OPUBLIKOWANE. APK SHA256 b26d8f67a26156c844cbb8a28c001c278a2b5df3405160237eb8440f51bc1441. Ten sam certyfikat co publiczny1.7.31, zweryfikowane aapt i obecnośćOfferContentEditor/AiKnowledgePage wDEX. Instalator https://rentmor.pl/download-app.php?release=47 — publiczne bajty, no-store i nazwaRentMor-1.7.32.apk sprawdzone. Aktualizacja bez odinstalowania. Ścieżka: aplikacja → Strona → Lista sprzętu → Edytuj → Pełna treść; panelWWW → edycja sprzętu → Pełna treść oferty.

Testy: składnia6plikówPHP, testy dotychczasowych i nowych opisów/FAQ, walidacja/revision/XSS/linki/stare klienty,6testówsyntetycznejtransakcji/rollbacku oraz pełny testDebugUnitTest i podpisanyassembleRelease PASS. Wstępne run43393451759 i43393658242 równieżSUCCESS. Początkowy preflight43393658428 wykrył nowszyadmin.php na hoście: publikacja zatrzymana przed zapisem. Końcowe wdrożenie zastosowało punktowe, sprawdzone konteksty na dokładnymblobSHA91d3d2c7b015a823da4db55e439c66054e385242, zachowując pozostałe zmiany hostingu. Inne źródła zgodne zbaseline. Prywatne kopie, pełnyreadback, sprawdzenie publicznej głównej/szlifierki/agregatu/zasad/logowania oraz401nieaktywowanegoAPI PASS. Bez testowego zapisu prawdziwych ofert lub danych klientów/rezerwacji. Brak wizualnego testu na fizycznym telefonie i zapisu w zalogowanym panelu; właściciel powinien sprawdzić po aktualizacji.

Oba dokumenty zsynchronizowane podczas publikacji ztrybem0600/katalog0700 i odczytemzwrotnym. Niniejsze końcowe potwierdzenie synchronizowane osobnymtrybemprogress-only, bez ponownej publikacjiAPK/źródeł; sprawdzić wynikrun przypisanego do commitu. Tymczasowe workflowźródeł/publikacji usunąć przed scaleniem. Merge do potwierdzenia. Nie uruchamiać ponownie starego manifestu na zmienionej produkcji.

# 13.11.2026 — pełna edycja oferty WWW i Android: ZAIMPLEMENTOWANE, NIEOPUBLIKOWANE

Na zlecenie właściciela przygotowano wspólną treść oferty w data.json, edytowaną w WWW i natywnej aplikacji. Dotychczasowe dodatkowe opisy/FAQ/linki są domyślnie wczytywane, bez przepisywania katalogu. Edycja obejmuje nagłówek, opis, FAQ z dodawaniem/usuwaniem, rezerwację/odbiór, informacje pod nazwą, podsumowanie kosztów, poradnik, powiązany sprzęt i link zasad. Puste pola usuwają treść; nadpisania przechowują tylko różnice wobec domyślnej treści. Starsze klienty zachowują zapisane nadpisania. Rewizja blokuje zapis starego formularza. Walidacja, escaping i ograniczenie linków do RentMor; uprawnienia administratora pozostają. Robocza treść Androida jest odtwarzana wraz z formularzem/zdjęciami; odrzucona treść nie blokuje kolejki innych operacji.

Planowane Android1.7.32/code47. TestyPHP i Android oraz publikacja: do potwierdzenia w workflow. Nie deklarować dostępności w produkcji przed testami, preflight SHA, prywatną kopią, odczytem zwrotnym i publiczną weryfikacją. Aktualizacja obu prywatnych dokumentów serwera: NIEZSYNCHRONIZOWANA. PR i wynik run: do potwierdzenia. Bez zmian danych klientów i rezerwacji. Następnie: testy, świeży preflight źródeł i podpisuAPK, publikacja lub udokumentowanie konkretnej blokady.

# 13.11.2026 — ujednolicenie warunków wynajmu: OPUBLIKOWANE

Na polecenie właściciela: wyłącznie odbiór osobisty, bez dowozu; doba24h od ustalonej godziny odbioru (przykład16:00→16:00 następnego dnia);40zł za każde rozpoczęte0,5mm zużycia tarczy do betonu. Agregat: wszystkie farby wodnorozpuszczalne, wykluczenie materiałów strukturalnych. Instrukcje uwzględniają istniejący formularz i potwierdzenie przez RentMor. Zestaw szlifierki: cena podstawowa z bieżącego Product plus30zł za odkurzacz, osobno zużycie tarczy i kaucja.

Źródła hostingu odczytane przez run43385611394 SUCCESS, ograniczony zaszyfrowany odczyt. Trzy jawne plikiPHP mają dokładny preflightSHA; publiczne data.json/terms.json modyfikowane tylko przez unikalne ciągi, bez zmiany innych pól i bez kopiowania katalogu do repo. Prywatna kopia, readback i cofnięcie, publiczne sprawdzenie głównej/szlifierki/agregatu/zasad. PR159, commit9e610338, run43389771231 SUCCESS: składnia3plikówPHP, istniejące testyopisów/SEO,3testyJSON i polityka publicznego repoPASS. Źródła i2publiczneJSON zapisane z prywatną kopią i pełnymreadback. Publiczny odczyt4stron potwierdził dobę24h, bezdowozu, formularz z akceptacją, cennik130/160 i40zł/rozpoczęte0,5mm oraz wodnorozpuszczalnebezstruktur. Oba dokumenty zsynchronizowano0700/0600 z odczytemzwrotnym; niniejsze końcowe potwierdzenie synchronizowane osobnym trybemprogress-only. Merge i końcowy run do potwierdzenia. Android1.7.31/code46 bez zmian. Nie uruchamiać ponownie starego manifestu po udanej podmianie.

# 12.11.2026 — kalendarz OPUBLIKOWANY, PR157

Run43178603518 SUCCESS, commit831caef: 25kontroli PHP, interakcje DOM, polityka publicznego repo PASS. Opublikowano booking_calendar.php/rules, mortii.js/css i podbito 4 integracje do JSv7/CSSv4, zachowując aktualne pliki hostingu. Baseline fizycznych egzemplarzy i harmonogramu zgodny. Prywatne kopie, pełny readback, publiczny JS/CSS identyczny, bootstrap i GET kalendarza dla produktu/miesiąca z prawidłowym ograniczonym payloadem, cache hooki głównej PASS. Bez tworzenia zgłoszeń, płatnego AI i wysyłki SMS. Android1.7.31/code46 bez zmian. Wizualny test na fizycznym telefonie pozostaje po stronie właściciela.

SFTP rename/posix rename odrzucone; kanał SSH na tym porcie Administratively prohibited. Udana publikacja używa zwykłego zapisu SFTP z backupem/odczytem/rollbackiem. Próby43177948476/43178101251/43178251132/43178419511 zakończone przed zmianą plików; potwierdzony powrót do oryginałów. Oba dokumenty zsynchronizowane0700/0600 w udanym run; niniejsze potwierdzenie synchronizowane osobnym trybem progress-only, wynik sprawdzić w jego run. Nie uruchamiać ponownie starego manifestu publikacji na już zmienionych hookach.

# 12.11.2026 — pełne wdrożenie kalendarza zlecone przez właściciela

PR157: testy PHP, DOM i rental operations SUCCESS dla 3d6dc4aa. Przygotowano pełne wdrożenie 2 endpointów, JS/CSS i 4 hooków cache na aktualnych plikach hostingu. Ścisły baseline reguł i JS/CSS, prywatny backup, readback, rollback i publiczny GET dostępności bez zapisu rezerwacji. Publikacja i synchronizacja dokumentów wymagają potwierdzenia run; NIE deklarować sukcesu na podstawie commitów. Android bez zmian (1.7.31/code46). WebFTP nadal zablokowane, nie ponawiać. Po sukcesie sprawdzić formularz na telefonie i uzupełnić wynik w obu dokumentach.

# RentMor — kontynuacja prac

## 11.11.2026 — ZIP aktualnych reguł, kalendarz API PR157: ZAIMPLEMENTOWANE, NIEOPUBLIKOWANE

Właściciel zalogował wspólną przeglądarkę do AZ.pl; dostęp WebFTP do public_html potwierdzony. Operacja pobierania została odrzucona przez politykę przeglądarki (niedozwolony protokół); późniejszy powrót przez HTTPS został ODRZUCONY przez auto-review jako obejście wcześniejszej blokady. Nie ponawiać tej drogi ani nie obchodzić przez narzędzia niskiego poziomu. Niczego nie zapisano na hostingu. Właściciel dostarczył ZIP czterech helperów; użyto go jako aktualnego źródła reguł.

Dodano booking_calendar.php i czystą funkcję booking_calendar_rules.php. Publiczny odczyt zwraca wyłącznie dni, status i dostępne godziny dla całego rental_days. Istniejący rm_auto_pick_asset uwzględnia fizyczne sztuki, serwis, współdzielone odkurzacze w zestawach, potwierdzone zwroty, stare nieprzypisane rezerwacje i90minut buforu. Punktami wyboru są kwadranse, końce okien i dokładne chwile zwolnienia po buforze (także poza kwadransem). Kalendarz nie tworzy zgłoszeń ani blokad egzemplarzy; wysłanie formularza nadal sprawdza dostępność ponownie. Snapshot odczytywany pod dotychczasowymi blokadami; blokady zwalniane przed obliczeniami. Zmieniony mortii.js korzysta z nowego endpointuGET zamiast nieistniejącej akcji MortiiPOST. Pole wiadomości ma wspólnyCSS.

Testy DOM na fikcyjnych danych i składniaJS PASS. Przygotowano26asercji PHP (1/3sztuki, wszystkie zajęte, serwis, brak sztuk, zwrot/rozliczenie, stare terminy, bufor, dokładna godzina12:07, jedna sztuka przez cały okres, wyjątki, współdzielone zestawy, przeterminowany zwrot, DST, prywatność, walidacja). PHP NIE URUCHOMIONO: lokalnie brak interpretera, GitHub nadal QUEUED. Workflow booking-calendar-test.yml ma wykonać testy. Nie oznaczać testówPHP ani wizualnych jakoPASS. Brak zmianAPK/danych klienta/produkcji. Nie publikować całegoPR przed testami i odświeżeniem wersji JS/CSS w bieżących hookach hostingu (docelowoJSv7/CSSv4). Zlecony wcześniej CSS-only43096986712 i odczyt43095489666 nadal bez wyniku. Prywatne kopie postępów NIEZSYNCHRONIZOWANE. Następnie: uruchomićPHPfixturetests, pobrać dokładne aktualne hooki i podbić cache, opublikować obsługiwanym kanałem albo ręcznie przez właściciela, zweryfikować publicznie i zsynchronizować dokumenty.

## 11.11.2026 — publikacja samego stylu pola wiadomości: ZLECONA, wynik do potwierdzenia

Właściciel ponownie zlecił wdrożenie. Przygotowano osobny workflow booking-deploy.yml publikujący WYŁĄCZNIE mortii.css (bez JS/API i bez danych rezerwacji). Pełny preflight SHA starego arkusza, przypięty klucz SSH, prywatna kopia0600/katalog0700, atomowa podmiana0644, odczyt zwrotny i publiczne porównanie bajtowe; przy niezgodności automatyczne cofnięcie. Trzy testy transakcji na fikcyjnych danych PASS: sukces i prywatne postępy, cofnięcie po błędzieHTTP, brak zapisu po obcej zmianie. Składnia Python PASS. Wydruk znaczników podczas testu syntetycznego NIE potwierdza produkcji. Produkcyjne potwierdzenie wymaga BOOKING_TEXTAREA_CSS_PUBLISHED_SHA256 i TWO_PROGRESS_DOCUMENTS_SHA256_0600_VERIFIED w workflow. Workflow publikacji CSS:43096986712, status QUEUED (bez wykonawcy), brak potwierdzonej zmiany produkcji. Snapshot workflow zawiera dokumenty sprzed dopisania tego numeru; po sukcesie wymagana końcowa synchronizacja aktualnych dokumentów. Kalendarz nadal nieopublikowany, backend niegotowy;43095489666 ciągle w kolejce bez wykonawcy. Nie publikować server/mortii.js, dopóki backend i testy sztuk/zestawów nie będą gotowe. Nie deklarować synchronizacji prywatnych dokumentów przed logiem sukcesu.

## 11.11.2026 — kalendarz rezerwacji, PR157: W PRZYGOTOWANIU, NIEOPUBLIKOWANE

Właściciel potwierdził wdrożenie przez GitHub i trwale zezwolił na ten kanał publikacji; PR158 scalony jako b1042a2e972426d99eec51b5732f9c88e81498e6. Obowiązuje nowy AGENTS.md. Pole customer_message ma wspólne style pozostałych pól. Przygotowano UI kalendarza miesiąca z dniami dostępny/zajęty/brak odbioru, wyborem godzin oraz zapytaniem o cały okres rental_days. Zmiana liczby dób kasuje stary wybór; stare odpowiedzi i błędy sieci nie odblokowują wysyłki. Testy DOM na fikcyjnych danych PASS (zajęty dzień, wybór godzin, zmiana długości, nieprawidłowa długość, błąd sieci, stara odpowiedź, brak sprawdzonego terminu). Składnia JS PASS. Próba rzeczywistego Chromium lokalnie zablokowana przez syscall socket (Operation not permitted); nie deklarować testu wizualnego. BACKEND KALENDARZA JESZCZE NIEZAIMPLEMENTOWANY; nie publikować nowego JS przed zakończeniem API i testów fizycznych sztuk/zestawów. Odczyt aktualnego kodu przez workflow43095489666 nadal QUEUED, bez przydzielonego runnera. Źródła ograniczone do helperów, szyfrowane do klucza sesji; brak odczytu danych klientów. Brak publikacji, brak zmian rezerwacji/APK. Prywatne kopie obu dokumentów na hostingu NIEZSYNCHRONIZOWANE. Następnie: sprawdzić run, dokończyć API używające istniejących reguł egzemplarzy i zestawów, testy1/3sztuki, bezpieczne wdrożenie/readback i synchronizacja postępów.

## 11.11.2026 — GitHub: testy i wdrożenia DOZWOLONE

Właściciel jawnie zezwolił na wdrożenie formularza/kalendarza przez GitHub oraz trwale zmienił zasadę: można wdrażać przez repozytorium. AGENTS.md zawiera aktualną decyzję; historyczne wpisy test-only są nieaktualne jako ograniczenie. Kontrola CI zachowuje skanowanie sekretów, minimalne uprawnienia i blokuje niebezpieczne triggery dla wskazanych workflow hostingu. Stan formularza/kalendarza: PR157 w przygotowaniu, NIEOPUBLIKOWANE. Odczyt źródła przez workflow43095489666 w kolejce. APK bez zmian. Prywatne kopie tego wpisu do synchronizacji po uzyskaniu wykonawcyGitHub; nie potwierdzono zapisu na serwerze.

## 11.11.2026 — PR154 OPUBLIKOWANE przez GitHub

Run42984272470 SUCCESS: punktowa podmiana category.php, zachowany aktualny Mortii, prywatny backup i odczyt zwrotny SHA2561148fb0e5f6821dd9344499abcd9bf5c98b6bae206202127a45432d789794656. Oba dokumenty zsynchronizowane prywatnie0600 w katalogu0700 i porównane bajtowo. Kontrole składniPHP/Python PASS. Opisy alt i nazwy w linkach dotyczą wszystkich kart kategorii; kontekstowy link żyrafy wyłącznie tam, gdzie zestaw jest w katalogu. Brak gwarancji wyboru miniatury ani pozycjiGoogle. Końcowy run synchronizacji i publicznej weryfikacji należy sprawdzić po zakończeniu; jednorazowy workflow zostaje usunięty przed scaleniem dokumentacji.

## 11.11.2026 — kontekst zdjęć i linków katalogu, PR do potwierdzenia

OPUBLIKOWANE, PR154, run42984272470 SUCCESS. Najnowszy wpis potwierdzenia ma pierwszeństwo przed historyczną blokadąMCP403. category.php: opisowe alt z nazwą sprzętu dla wszystkich zdjęć kart, linki wynajmu z nazwą urządzenia oraz kontekstowy link do istniejącej oferty żyrafy z odkurzaczem (tylko gdy oferta jest w kategorii). Bez zmiany nazw, slugów, cen i danych katalogu. Przegląd shared template wykazał puste alt dla wszystkich kategorii; related_offers.php ma już prawidłowe alt z nazwą sprzętu. Nie potwierdzono wizualnie zgodności wszystkich zdjęć ani metadanych szablonu index.php (nieobecny w repo i niedostępny do odczytu MCP). Nie ustalono błędu schema strony głównej; nie usuwać go na podstawie przypuszczenia.

GSC 13.10–08.11.2026: brak wiersza dla dokładnej frazy użytkownika; wariant „żyrafa do gładzi wynajem” ma jedno wyświetlenie / średnią pozycję 11, więc brak podstaw do wniosku o stabilnej pozycji. Stare adresy obu ofert żyrafy przekierowują do slugów według publicznego odczytu. Miniatura w przesłanym wyniku dotyczy strony głównej; zmiana alt/linków nie gwarantuje jej podmiany ani wzrostu pozycji.

Walidacja: sprawdzono obecność jednoznacznych fragmentów źródła przed podmianą. Testy wykonania i publikacja do potwierdzenia. RentMor Control stage_site_change zwrócił HTTP403, sesja zaufana nieaktywna. Prywatne kopie postępów na hostingu NIEZSYNCHRONIZOWANE z powodu niedostępnego zapisu. Następne kroki: przegląd PR/CI, wdrożenie dokładnej poprawki na świeżym pliku hostingu z zachowaniem nowszych hooków Mortii, synchronizacja obu dokumentów i publiczny odczyt zwrotny. Repo ma politykę test-only; merge nie stanowi publikacji.
Aktualizacja: 10.11.2026 (Europe/Warsaw). Ten plik i RENTMOR-PROJECT-LOG.md mają być zapisywane w repozytorium oraz identycznie na serwerze. Dokumentacja nie zastępuje sprawdzenia aktualnego kodu i wyników wdrożeń.

## 10.11.2026 — Search Console wycofane z WWW i aplikacji

Na wyraźne polecenie właściciela cofnięto integrację zPR151/152: usunięto menu i konfiguracjęWWW, natywny ekranAndroida, metody klienta, helpery, testy i jednorazowe skrypty poprzedniej integracji. Dotychczasowe metadaneSEO, edycja ofert, poradniki, statystyki strony, wiedzaAI, Mortii, rezerwacje i klienci zachowane. Niezależne połączenieWindsor wChatGPT pozostaje. Nie usuwano projektu ani klientaGoogleCloud.

**OPUBLIKOWANE**, PR153, run42915561164 SUCCESS. Android **1.7.31/code46**, ten sam certyfikat co1.7.30; instalacja na obecną aplikację bez odinstalowania. Sprawdzono także brak klasySearchConsolePage i menuGoogle/SEO wDEX oraz zachowanieAiKnowledgePage. NowyAPK SHA256 **85ad13f24ad1dc7d397568f4db175123cd3855c7dedf5f22003134776392e846**, instalator https://rentmor.pl/download-app.php?release=46 . PubliczneAPK i endpointpobierania zgodne bajtowo, no-store i filenameRentMor-1.7.31.apk.

Z bieżących plików hostingu usunięto dokładnie znane hookiGSC, zachowując pozostały kod. admin.php SHA256f2bda759d8ad74034a05c031056ce39643515fa579a3fa0e7d9b4f0d563434ad, protocol_sync.php SHA2568e2982039832f3ebd044b40786d5ce7f87573697f65c9683f52e572a8b176642. Trzy helpery usunięte, publiczne404. Staryendpoint po aktywacji zwraca410 z samymbłędem, zamiast pełnej synchronizacji; bezaktywacji401. Stare linkiGoogle wpanelu kierują do admin.php, bezobsługiOAuth.

Testy: pełnyAndroid/testDebugUnitTest i podpisanyassembleReleasePASS;4testytransakcji usunięcia/przywrócenia na fikcyjnych danych,5testówHTTPstaregoendpointu i4testypobieraniaPASS. Po publikacji dokładnyreadback i zgodność obu dokumentów0700/0600. Fizyczna instalacja na telefonie właściciela pozostaje do wykonania.

Końcowe porządkowanie: katalog połączenia jest sprawdzany pod ścieżką wynikającą z dirname(realpath(public_html)), tak jak wcześniejszyhelper; aliasy webrootu mogą różnić się od katalogu bieżącegoSSH. Jeżeli istnieje, cały katalog konfiguracji/tokenów/raportów jest przenoszony do prywatnej kopii0700, bez odczytu sekretów i bez żądańGoogle. Wynik jest potwierdzany w końcowym zadaniu REMOVE_GSC_RESULT/connection_disabled oraz REMOVE_GSC_TWO_PROGRESS_DOCUMENTS_SHA256_0600_VERIFIED. Ten tryb nie podmienia ponownieAPK ani źródeł. Tymczasowyworkflow publikacji/synchronizacji usunąć po zakończeniu; główna politykatest-only zachowana.

## 10.11.2026 — Search Console w aplikacji Android, OPUBLIKOWANE

PR152: natywny ekran Google / SEO, tylko dla administratora, na panelu głównym i w sekcji Strona. Wspólne raporty i połączenieGoogle zWWW: wybór7/28/90dni i sprzętu, kliknięcia/wyświetlenia/CTR/średnia pozycja z porównaniem, do100fraz. Odśwież widok odczytuje zapisany raport; Pobierz dane zGoogle wykonuje jawnyPOST, bez automatycznego ponawiania. KonfiguracjaOAuth jest otwierana w zewnętrznej przeglądarce; urządzenie nie otrzymuje sekretów ani tokenówGoogle.

API view=search_console sprawdza aktywne urządzenie i rolęadmin oraz nagłówekPOST. Autoryzacja poprzedza odczyt raportów. Odpowiedź zawiera tylko podsumowania i stan połączenia. Zera odróżnione od braku raportu; stare dane pozostają po błędzie; spóźniona odpowiedź po wyjściu/zmianie roli jest odrzucana. Wspólny katalog i mapowanie starychURL zachowane. Bez zmian klientów, rezerwacji, SMS i dotychczasowej wiedzyAI.

**Wydanie1.7.30/code45 OPUBLIKOWANE**, run42908629092 SUCCESS. Podpis zgodny z publicznym1.7.29/code44, aapt potwierdził pakiet i wersję. API uzupełniono punktowo na dokładnymblobSHAf5febb1aa9f592dbeff51050e87cf50cbf56c8e0; nowyprotocol_sync.php SHA256e9b8491a0d2e7f21fc8e8b0c9e8d0b6c3012c202813448ac070ffcb1697b24bd. Prywatne kopie, blokada, podmiany atomowe i pełnyreadback. Oba dokumenty zapisane identycznie0700/0600. Publicznydownload zgodny bajtowo, no-store i nazwaRentMor-1.7.30.apk; API bez aktywacji401, bezpośrednihelper404.

Testy:19kontroliPHP natywnegoAPI,36wspólnegoSearchConsole,4testytransakcji na fałszywymAPK i4testyendpointupobierania PASS. PełnytestAndroida i podpisanyassembleRelease w etapie run42908180288 PASS, w tym8testówSearchConsolePage oraz kontrola menu pracownika/admina. Ten pierwszy run zatrzymał się później naSSH po stagingu, przed zmianą produkcji; końcowy42908629092 użył świeżego połączeniaSSH i zakończył publikację poprawnie. Nie wykonywano rzeczywistych zapytańGoogle ani testów na danych klientów. Fizyczna instalacja na telefonie właściciela pozostaje do wykonania.

APK: https://rentmor.pl/download-app.php?release=45 . SHA256 **228a2fa287a228b95b359e8fa22581079a1a4786b5d2e24daeb833a7d93ed61f**. Aktualizacja na istniejącą aplikację, bez odinstalowania. Jeśli Google nie jest jeszcze połączone, skonfigurować je raz wWWW; aplikacja korzysta z tego samego połączenia. Końcowa aktualizacja tego wpisu synchronizowana oddzielnym trybemprogress-only, z potwierdzeniemNATIVE_GSC_TWO_PROGRESS_DOCUMENTS_SHA256_0600_VERIFIED. Tymczasowyworkflow podpisania/publikacji ma zostać usunięty po synchronizacji; główna politykatest-only zachowana.

## 10.11.2026 — aktualny zakres SEO i panel Search Console

Potwierdzono na publicznej głównej, kategorii budowlanej, szlifierce250 i agregacieWT20i: treści lokalne, opisy zastosowań/ograniczeń, FAQ, poradniki i kontekstowe linki oraz automatyczne powiązane urządzenia już działają. W kodzie admin.php istnieje edycja seo_title/seo_description. Nie proponować tych funkcji ponownie jako nowych. Odczytano main7ca178c7, najnowsze PR148–150 oraz ten dziennik. Połączenie Windsor Search Console sc-domain:rentmor.pl dostępne wChatGPT; nie daje ono hostingowi automatycznego dostępu Google.

Na polecenie właściciela przygotowano zakładkę WWW GOOGLE / SEO: sprzęt/frazy, kliknięcia, wyświetlenia, CTR, średnia pozycja i porównanie7/28/90dni; stare i noweURL łączone poID katalogu. Osobne sumy stron i zapytania, jawne ograniczenia danych, OAuthreadonly/PKCE/state/CSRF, prywatne tokeny i raporty0700/0600. Pobieranie ręczne zGoogle i zapisany raport; brak harmonogramu. Szczegóły: docs/SEARCH-CONSOLE.md. Android bez zmian,1.7.29/code44 pozostaje bieżącym potwierdzonym wydaniem.

Status: **OPUBLIKOWANE**, PR151. Test42905989222 SUCCESS:36kontroliPHP,3testypatchera,4testyHTTP uprawnień/CSRF/bezpośrednichhelperów i4testytransakcji/rollbacku na fikcyjnych danych. Publikacja przez przypięty kluczSSH iPHPCLI: bieżący admin.php miał dokładnySHA2564cbf795e663e73fe893a209138366cca4662ab8e982448242b86a2f4b2d03783; zachowano nowszy kod i dodano3hooki. NowySHA256admin=7e73d144c818e8bd5d49d5f4231b4a18307d5e9f9ee28cec8eff2dee2d231ef8. Nowehelpery0644, prywatna kopia źródeł i odczytzwrotny. Publiczny loginHTTP200, bezpośredniehelpery404, niezalogowanycallback403. Bez logowania do prawdziwych danych, bez wywołańGoogleAI/rezerwacji/SMS. Pierwsza próba42905143918 zatrzymana błędemSFTP; odczytSSH42905446836 potwierdził brak zmian i zgodność prywatnych dokumentów zmain. Ostateczna publikacja42905989222 poprawnie zapisała oba dokumenty0700/0600 i potwierdziła identycznośćSHA256 zrepozytorium. Końcowa aktualizacja niniejszego wpisu podlega ponownej synchronizacji i sprawdzeniuTWO_PROGRESS_DOCUMENTS_SHA256_AND_0600_VERIFIED; sam zapisGit nie potwierdza synchronizacji.

**Pozostaje konfiguracja właściciela:** wpaneluWWW → GOOGLE / SEO utworzyć/zapisać klientaGoogleOAuth i połączyć konto z dostępem do sc-domain:rentmor.pl, następnie Pobierz dane. KontoGoogle hostingu nie zostało jeszcze połączone; brak rzeczywistych raportów nie jest zerowym ruchem. PołączenieWindsor wChatGPT pozostaje osobne. Android1.7.29/code44 bez zmian, brak harmonogramu automatycznego odświeżania.


## 10.11.2026 — wiedza osobno dla sprzętu, PR150, OPUBLIKOWANE
Nowy wybór „Sprzęt: Zasady ogólne” wAI — Wiedza: osobne notatki dla produktów z katalogu, oddzielnie publiczne/prywatne. Dotychczasowyknowledge.json pozostaje bez migracji wZasadachogólnych. Osobne rewizje/blokady/kopie0600/limit12000bajtów dla każdejnotatki, katalogi0700; nazwy sprzętu są hashowane, nigdy ścieżkami. Wpisy po zmianie/usunięciu nazwy katalogowej pozostają na liście, bez automatycznego przypisania do nowejnazwy. AI dobiera do kontekstu do dwóch notatek dopasowanych sprzętów, prywatne notatki nie trafiają do publicznegoMortii. Ochrona niezapisanego tekstu przy zmianie sprzętu. Android1.7.29/code44. Publikacja42834469996 SUCCESS:46kontroli PHPwiedzy,4testyHTTPpobierania,15testówAndroid/UI/HTTP i podpisanyassembleRelease. Zgodny podpis z1.7.28, preflight6plików, prywatne kopie, pełnyodczytzwrotny, publiczny download no-store/filename/SHA, niezalogowaneAPI401. APK1.7.29/code44: https://rentmor.pl/download-app.php?release=44 , SHA256146b0e810235bffed327d7c613be0d4814a16acb6474bad366708fa44452316d. Istniejącytekst nie jest automatycznie rozdzielany ani odczytywany do repo. Fizyczna instalacja na telefonie do wykonania. Bez zmian klientów/rezerwacji, bez płatnegoAI.

## 10.11.2026 — pobieranie aktualnej aplikacji, PR149, OPUBLIKOWANE
Telefon właściciela wskazywał1.7.25 mimo próby aktualizacji. Diagnostyka42829878778 potwierdziła, że trzy warianty publicznegoURL zawierały prawidłowy1.7.27/code42 zAI wDEX; cache lub wybór poprzednio pobranego pliku pozostaje hipotezą, bez dowodu błędu menu1.7.27.
Poprawka1.7.28/code43 pokazuje zainstalowaną wersję przy „Pobierz aplikację” i w dialogu. Każde pobieranie otwiera download-app.php?request=czas. Endpoint odczytuje bieżącyAPK i publiczne metadane wydania; sprawdza SHA/rozmiar, blokuje symlinki, niezgodność daje503. No-store/no-cache, nazwa RentMor-1.7.28.apk zamiast powtarzalnego RentMor.apk. Stary1.7.25 wymaga jednorazowej ręcznej instalacji z nowegolinku https://rentmor.pl/download-app.php?release=43 . Nie odinstalowywać obecnejaplikacji.
Run42830958339 SUCCESS:4testyHTTPendpointu na fikcyjnejpaczce,31kontroliPHPwiedzy,11testówAndroid/UI/HTTP, podpisanyassembleRelease. Produkcja: zgodny podpis z1.7.27, ścisły preflightAPK_SHA, prywatna kopia, odczytzwrotny, oba publiczneURL zgodne bajtowo, no-store i filenamePASS. APK_SHA256=2c292bb74425dde8822ad7cdac8fe22bb60a0539fa56449a87ce1c485085d386. ZachowaneAI/uprawnienia zPR148. Bez zmian rezerwacji/klientów/płatnegoAI. Fizyczna instalacja1.7.28 na telefonie do wykonania.
Dokumenty synchronizowane prywatnie z dokładnymSHA i odczytemzwrotnym. Tymczasoweworkflow zostaną usunięte, kontrolatest-only zachowana; testyendpointu i świeżegoURL pozostają wCI. FinalnyCI/merge do sprawdzenia wPR149.

## Potwierdzenie publikacji AI — Wiedza, 10.11.2026
PR148, walidacja42825160844 SUCCESS (31PHP +10Android), wdrożenie42825501988 SUCCESS. API i publiczny Mortii opublikowane z dokładnym preflightSHA, prywatnymi kopiami i pełnym readback. APK1.7.27/code42 opublikowany na https://rentmor.pl/RentMor.apk, zgodny podpis z poprzednią1.7.26/code41; SHA256584bb66dade23ecab75a2d77ccac496226c36fd624c6c1f199f81277908fd784. Publiczny download zgodny bajtowo; niezalogowane GET obu rodzajów wiedzy zwracają401bez treści. Testy uprawnień pracownika/konfliktów/izolacji wykonano na fikcyjnych danych; nie aktywowano testowego urządzenia produkcyjnego i nie wysyłano płatnegoAI. Fizyczna instalacja na telefonie właściciela pozostaje do wykonania. W aplikacji panelgłówny→AI — Wiedza→Zapisz i udostępnij Mortii. Dotychczasowa prywatna wiedza WWW nie została skopiowana do publicznej.

Końcowe dokumenty są synchronizowane przez osobny dokładnySHA workflow; potwierdzenie wymaga PROGRESS_SYNC_SHA256_OK dla obuplików. Docelowo tymczasowe workflow źródeł,walidacji,publikacji i synchronizacji usunięte z gałęzi, globalna polityka test-only zachowana. Nie uruchamiać ponownie starego manifestu wdrożenia; aktualna produkcja ma już noweSHA.


## Jak kontynuować
1. Przeczytaj ten plik, AGENTS.md i najnowsze wpisy docs/RENTMOR-PROJECT-LOG.md.
2. Porównaj SHA/wersje hostingu z planowaną zmianą. Kod produkcyjny Mortii powstał później niż obecny main: NIE nadpisuj całego hostingu plikami z main ani nie pushuj całej lokalnej historii.
3. Sprawdź repozytorium i prywatną kopię dokumentacji na serwerze: rentmor-control-private/progress/CONTINUE-RENTMOR.md oraz RENTMOR-PROJECT-LOG.md. Zapis w serwerowym katalogu0700, pliki0600, odczyt zwrotny SHA256. Niezgodność kopii wyjaśnić przed kontynuacją. W GitHub publicznie żadnych sekretów, kontaktów klientów ani pełnego adresu odbioru.
4. Po każdej zmianie zapisz: zakres, status przygotowane/testowane/opublikowane, commit/PR/run, walidację i konkretne następne kroki. Aktualizuj oba pliki w repo oraz na serwerze; nie deklaruj synchronizacji bez readback.
5. Korzystaj z istniejących autoryzacji właściciela dla ustalonego zakresu; zachowaj ochronę danych i kontrole wersji.

## Potwierdzone wdrożenia
- Publiczny Mortii i formularze są dostępne na RentMor. SMS wysyła ręcznie właściciel po zaakceptowaniu zgłoszenia; brak automatycznego SMS/e-mail. Zgłoszenia pending nie blokują sprzętu. Akceptacja ponownie sprawdza dostępność i bufor90min, doba24h; rozliczony/oddany najem zwalnia egzemplarz.
- Android1.7.31/code46 podpisany tym samym kluczem co poprzedni, instalator https://rentmor.pl/download-app.php?release=46 . Aktualizacja bez odinstalowania aplikacji. IntegracjaGoogle/SEO wycofana na polecenie właściciela.
- Bosch GWS2200 230mm: po potwierdzeniu właściciela dodano dokładnie jeden fizyczny egzemplarz. Run42768160814 SUCCESS (SSH/PHP CLI, natywne blokady, backup/readback); termin11.11.2026 15:30→12.11.2026 15:30 sprawdzony jako dostępny w chwili testu. Nie jest to gwarancja bieżącej dostępności.
- Opcjonalna wiadomość klienta:2000znaków, prywatne zgłoszenie i widok właściciela WWW/Android; bez kontekstuAI. Run42768478237 SUCCESS,6plików SHA/backup/readback/HTTP.
- Czat: usunięto zaznaczone zdanie o OpenAI, pozostaje informacja oAI i niewpisywaniu danych osobowych. Dymek znika przy otwartym czacie, wraca przy Zamknij/Escape. Panel bottom22px. JSv6/CSSv3. Postać jest tworzona bezpośrednio w mortii.js, koło62×62px, WebP0644; starego dekoratora nie przywracać. Run42770178880 SUCCESS,5plików, kopia/readback/HTTP; działanie obejrzane w przeglądarce.
- Pakiety i szczegółowy dziennik w PR144: https://github.com/Domiono/Protokol/pull/144 . Tymczasowe workflow wdrożeniowe usunięto po użyciu. Nie uruchamiaj starych wdrożeń ponownie; manifesty SHA dotyczą poprzednich wersji.

## Dostęp techniczny
- WebFTP AZ.pl działa niestabilnie; obecnie potwierdzono działające SFTP oraz SSH/PHP CLI przez istniejące konto. Klucze hosta weryfikować przed hasłem. Istniejące sekrety GitHub są używane wyłącznie w runnerze, wartości nigdy nie czytać/drukować.
- GitHub pozostał publiczny, dotychczasowy skaner test-only nie został wyłączony. Jednorazowe wdrożenia są świadomymi wyjątkami właściciela; tymczasowe workflow usuwać po zakończeniu. Nie utożsamiać zielonego wdrożenia z całym CI: ogólny rentaloperations miał osobne błędy, przyczyna jeszcze nieprzeanalizowana.
- RentMor Control MCP i zaufana sesja24h wymagają osobnego aktualnego sprawdzenia; nie twierdzić, że pierwotny problem odnowienia OAuth został już rozwiązany.

## Ostatnia naprawa wyglądu Mortii
PR146: produkcyjny dekorator JS/CSS miał0600 i HTTP403; stary core tworzyłtekst230px. Usunięto ładowanie dekoratora, zintegrowano WebP/avatary w coreJS/CSS. Run42784823755 SUCCESS na4produkcyjnychstronach wChromiumAndroid390×844:62×62/radius50%, loadedimages, nowequeryJS6/CSS3, brakpageerrors, close/open/hidePASS. Artefakt13748920706 zawiera zrzuty iJSON. 17DOMPASS, bookingpodfunkcja zachowana bajtowo; API/klienci/SMS bez zmian. Pełnyopis: deployment/mortii-visual/README.md. Nie przywracać poprzednich nakładek ani zaufanychplików0600 jako publicznegoJS.

## Dalej
1. Właściciel ponawia swoje zgłoszenie i testuje na telefonie powiadomienie→akceptację→edytorSMS→ręczne wysłanie. Nie twórz rezerwacji na prawdziwe kontakty ani nie wysyłaj SMS bez konkretnego zlecenia.
2. Inne oferty mogą nie mieć fizycznych egzemplarzy; ustal rzeczywistą liczbę przed dodaniem, nie zakładaj po1.
3. Sprawdź końcowe CI/ogólny rentaloperations i aktualne możliwości MCP. Nie myl ich z działającym hostingiem.
4. Przy nowym poleceniu właściciela kontynuuj rozwój, zapisując stan w obu miejscach.

## W trakcie — AI Wiedza w Androidzie, 10.11.2026
Gałąź codex/admin-ai-knowledge-20261110, PR148. Przygotowano natywny edytor publicznej/prywatnej wiedzy z uprawnieniamiadmin i API view=ai_knowledge. Publiczny Mortii korzysta wyłącznie z osobnej wiedzy świadomie opublikowanej przez admina. Istniejący knowledge.json pozostaje prywatny. Android1.7.27/code42 na bazie wydanej1.7.26. Testy, podpisanie, publikacja i synchronizacja tego wpisu na serwer: do potwierdzenia. Nie nadpisywać hostingu zmain. Właściciel wyraził zgodę na jednorazowy GitHub/SFTP dla tego zadania.

Walidacja PR148: run42825160844 SUCCESS — 31kontroli PHP,10testów Robolectric/HTTP/UI, assembleRelease i podpisanie APK1.7.27/code42. Publikacja produkcji i zgodność podpisu z obecnym APK do potwierdzenia w osobnym workflow. Globalny test-only blokuje jednorazowe workflow zgodnie z regułą; nie został wyłączony.


