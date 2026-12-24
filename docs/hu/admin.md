# Admin-kézikönyv

Az admin mindent megtehet: a tartalmon kívül a részlegeket, az arculatot és a felhasználókat is kezeli. A tartalom (linkek, üzenetek, sorrend) a [szerkesztői kézikönyvben](editor.md) van, a telepítés, a frissítés és a mentés a [telepítési leírásban](installation.md). Mindhárom ott van a **Súgó** menüpontban is. A félkövér szavak pontosan így szerepelnek a képernyőn.

## Az első lépések

1. Menü: **Részlegek**, majd **Új részleg**. Otthonra vagy kis csapatnak egy is elég, ilyenkor mindenki annak az oldalát kapja.
2. Menü: **Kategóriák**, majd **Új kategória**. Ezek az oldal kártyái, például „Naponta” vagy „Eszközök”.
3. Menü: **Linkek**, majd **Új link**.
4. Menü: **Arculat**: cím, logó, színek.
5. Menü: **Felhasználók**: akik segítenek a linkek kezelésében.

## Részlegek és hálózatok

A részleg a cég egy része, saját oldallal. A látogató nem lép be: a program a gépe hálózatából tudja, hová tartozik.

![Egy részleg a hálózataival](pictures/unit.png)

- **Név**: az oldal tetején látszik.
- **Rövid név**: a böngészőfül címében és a szerkesztő listáiban látszik. Üresen hagyható.
- **Címrész**: a részleg oldala ezen a címen más hálózatból is megnyílik, például `/iroda`.
- **Hálózatok**: soronként egy, például `192.0.2.0/24`. A hálózat gazdája tudja megmondani őket. Ha több részleg is illik, a legszűkebb hálózat dönt.
- **Letöltés engedélyezve**: elmentheti-e a látogató az oldalt internet nélkül is megnyíló fájlként.
- **A részlegválasztón**: a részleg neve mellé **Ikon** és **Rövid leírás** kerülhet, például „Ügyintézés, iratok”. Mindkettő üresen hagyható.

Ismeretlen hálózatról, például otthonról, a látogató választ részleget, és a böngésző megjegyzi. Ez átállítható: [Részlegválasztó](#részlegválasztó).

Ez kényelem, nem védelem: bármelyik részleg oldalát bárki megnyithatja. Bizalmas adat nem való ide.

### Jó-e a hálózat?

Nyisd meg a **Hálózati segítő** menüpontot a részleg egyik gépén. Kiírja a gép címét, és hogy melyik részleget kapja.

![Hálózati segítő](pictures/network-check.png)

Ha minden gépen ugyanazt a címet mutatja, proxy van közbeiktatva: [mi a teendő](installation.md#fordított-proxy-mögött).

## Ki lát egy linket

A link űrlapján a **Ki látja** résznél:

- **Minden részleg**: a később felvett részlegeknél is látszik. Az ilyen linket csak admin módosíthatja.
- **Csak ezek a részlegek:** ezek szerkesztői módosíthatják, ha másé nem.

A **Részlegenként eltérő** résznél egy közös linknek valamelyik részlegnél más webcíme vagy megjegyzése lehet.

Egyetlen részlegnél egyik sincs az űrlapon: mindenki minden linket lát.

## Kategóriák

**Cím**, **Ikon** és **Oszlop** (balról számolva). Üres kategória nem látszik az oldalon. Törölni csak üreset lehet, ezért előbb tedd át a linkjeit.

## Arculat

![Az arculat az előnézettel](pictures/look.png)

- **Logó**: PNG, JPG vagy WebP. Mellette két sor feliratnak van hely.
- **Kész színek**: tíz készlet. Ha választasz egyet, kitölti a négy lenti színt, és mindegyik átírható.
- A betűk színét és a sötét színeket a program számolja, így minden olvasható marad.
- **Betűtípus**, **Oszlopok száma** és **Nyelv**: a kezdőlapé.
- **Világos vagy sötét**: **A gép beállítása szerint** esetén a látogató az oldal alján átválthatja.

A kezdőlapra csak mentéskor kerül ki.

### Részlegválasztó

Az arculat **Részlegválasztó** részénél döntöd el, mit kap az ismeretlen hálózaton lévő gép. Egyetlen részlegnél nincs hatása. Az előnézet akkor mutatja, ha fölötte az **Ismeretlen hálózatról** lehetőséget választod.

- **Automatikus**: a látogató választ részleget, és a böngésző megjegyzi. Ez az alap, amíg át nem állítod.
- **Kikapcsolva**: egy üzenetoldal jelenik meg, választani nem lehet. A korábbi választás sem számít. A részleg oldala a saját címén továbbra is megnyílik.
- A részlegeket a program rendezi el: ötig egymás alatt vannak, többnél két vagy három oszlopban. Telefonon mindig egy oszlop van.
- Mindkettőnek átírható a címe és a szövege. Az üres mező az alapfeliratot jelenti.
- **Minden oldal csak a saját hálózatából**: kikapcsolt választónál látszik. Ekkor a részleg oldala és letöltése csak a saját gépein nyílik meg. Más részleg gépe a saját oldalára jut, az ismeretlen az üzenetoldalra.

Mielőtt kikapcsolod, add meg minden részleg hálózatait; az űrlap név szerint kiírja, melyiknek nincs. Utána nézd meg néhány gépen a **Hálózati segítő** menüpontot. A **Kezdőlap** melletti lista csak azt mutatja, ami a te gépedről megnyílik.

Ha az oldalakat a saját hálózatukra korlátozod, az rád is vonatkozik: máshonnan a **Megtekintés** hivatkozás sem nyitja meg őket, csak az előnézet mutatja. A már letöltött fájl megmarad annál, akinél van.

Ez is kényelem, nem védelem. Ha egy oldalt valóban le kell zárnod, azt a szerveren tedd meg, például a Traefikben egy címlistával.

## Felhasználók

1. Menü: **Felhasználók**, majd **Új felhasználó**.
2. **Felhasználónév**: ezzel lép be, ékezet nélkül.
3. **Szerepkör**: a **Szerkesztő** a **Részlegek** mezőben megadott részlegek tartalmát kezeli, az **Admin** mindent.
4. **Jelszó**: legalább 14 karakter; több, egymáshoz nem kapcsolódó szó jó jelszó. Később maga is átírhatja.

- Ha valaki elfelejtette a jelszavát, kattints rá, és adj meg egy **Új jelszó** értéket.
- Ha valaki elmegy, kapcsold ki nála az **Aktív** mezőt. A program azonnal kilépteti. A napló megőrzi, amit csinált.
- Az utolsó admin nem törölhető és nem kapcsolható ki. Érdemes két admint tartani.

## Napló és lomtár

- **Napló**: ki, mikor, mit módosított, a régi és az új értékkel. Nem írható át és nem törölhető.
- **Lomtár**: minden törölt tétel visszaállítható innen. **Végleges törlés** csak adminnak lehetséges.

## Mentés és betöltés

![Mentés és betöltés](pictures/save-and-load.png)

A **Mentés fájlba** egyetlen fájlt készít a részlegekből, a linkekből, az üzenetekből és az arculatból. Egy állapot megőrzésére jó, vagy arra, hogy átvidd egy másik példányba. Felhasználó és jelszó nincs benne.

Betöltés:

1. Válaszd ki a fájlt, majd **Fájl ellenőrzése**. A program megmondja, mi változna. Hibás fájltól semmi nem változik.
2. **Betöltés**. A fájl tartalma mindennek a helyére lép, a lomtár kiürül. A felhasználók maradnak. Előtte teljes mentés készül.

Ez nem teljes mentés: arról a [telepítési leírás](installation.md) szól.

## Időnként

- Készíts rendszeresen teljes mentést, és másold át egy másik gépre.
- Próbáld ki egyszer, vissza tudod-e állítani.
- Frissíts, ha van új verzió; [mi változott](../../CHANGELOG.md) (angolul).
- A verziószám a menü alján és a monogramod menüjében látható.
