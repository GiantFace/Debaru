// GENERÁLT: OSM valós épület-körvonalak (© OpenStreetMap közreműködők, ODbL).
// A gen_osm.py állítja elő az Overpass-adatból. Kézzel ne szerkeszd; a feliratok
// az i18n-ben: siteGuide.*  A Debaru épülete a pin alapján van kiemelve (dest).
// KIVÉTEL: a "route" és a "markers" kézzel javított, a helyszínen bejárt tényleges
// nyomvonal alapján: a csarnok NYUGATI oldalán le, majd a csarnok és a Debaru közötti
// udvarban keletre, a Debaru ÉSZAKI oldali bejáratáig (kb. 263 m a sorompó után).
// A vonal a behajtónál kezdődik, nem az utcán: a Prielle Kornélia utca kétirányú,
// egy utcai rávezető szakasz azt sugallná, hogy csak az egyik irányból lehet jönni.
// Az épület-feliratok az OSM name mezőjéből valók (label), kivéve a "labelKey"
// mezőt: az fordítható, leíró felirat olyan épülethez, aminek nincs OSM-neve.
// Csak a nyomvonal mentén tájékozódást segítő épületek kapnak feliratot.
// A nagy komplexum a Kodolányi János Egyetem Budapesti Campusa (Prielle Kornélia
// u. 47-49.). Az OSM-ben ez a poligon tévesen "Porsche Buda"-ként (45.) szerepel,
// ezért itt a helyszíni ismeret az irányadó, nem az OSM name mező. Az utca ÉSZAKI
// oldalán viszont NINCS Kodolányi, az ottani feliratot ezért levettük.
// Csak a sorompó (gate) kap lat/lon-t: a telephelyen belülre nem lehet navigálni,
// a bejárathoz autóval nem lehet közvetlenül odamenni. A koordináta valós WGS84,
// a Prielle Kornélia utca OSM nyomvonalára illesztve (<0,05 egység hiba) — ebből
// készül a Google Maps / Waze link.
// Az "at" + "label" mezős utak neve a vonal mentén (textPath) jelenik meg.
// Újragenerálásnál ezeket a mezőket vissza kell írni.
export const siteGuide = {
  "viewBox": "0 0 760 954",
  "attrib": "© OpenStreetMap közreműködők",
  "buildings": [
    {
      "d": "M 321.6 350.9 L 310.7 348.6 L 289.3 344.0 L 269.7 339.8 L 260.3 337.8 L 241.1 333.7 L 238.7 333.2 L 243.8 309.6 L 179.4 295.8 L 174.4 319.3 L 115.2 306.6 L 109.4 333.4 L 78.8 326.8 L 67.4 380.1 L 56.3 431.6 L 87.5 438.2 L 69.6 519.9 L 56.1 517.5 L 46.9 528.7 L 38.3 546.3 L 35.8 558.5 L 34.1 566.5 L 34.0 587.1 L 36.8 602.2 L 97.0 615.2 L 98.5 608.3 L 261.3 642.4 L 321.6 350.9 Z",
      "label": "Kodolányi János Egyetem",
      "lx": 149.0,
      "ly": 434.7
    },
    {
      "d": "M 248.2 808.9 L 256.8 768.7 L 211.7 759.0 L 217.1 733.7 L 188.8 727.6 L 183.2 753.3 L 144.4 745.0 L 135.8 784.7 L 248.2 808.9 Z"
    },
    {
      "d": "M 372.0 244.6 L 410.1 248.0 L 407.0 283.8 L 423.9 285.3 L 419.4 336.3 L 403.0 334.8 L 401.0 357.2 L 362.4 353.8 L 372.0 244.6 Z"
    },
    {
      "d": "M 402.4 391.8 L 361.8 387.7 L 349.4 509.1 L 390.1 513.2 L 398.6 429.0 L 402.4 391.8 Z"
    },
    {
      "d": "M 346.3 627.3 L 526.6 628.4 L 525.9 750.3 L 345.6 749.2 L 346.3 627.3 Z",
      "labelKey": "siteGuide.labels.hall",
      "lx": 436.0,
      "ly": 689.0
    },
    {
      "d": "M 524.9 269.3 L 565.3 277.7 L 559.7 304.8 L 557.6 314.7 L 535.4 309.9 L 517.2 306.2 L 517.6 303.8 L 521.7 285.2 L 524.9 269.3 Z"
    },
    {
      "d": "M 577.8 332.6 L 620.0 332.5 L 620.3 437.4 L 620.3 444.4 L 620.4 449.4 L 578.1 449.6 L 577.8 332.6 Z"
    },
    {
      "d": "M 565.3 277.7 L 618.6 288.8 L 613.0 316.0 L 559.7 304.8 L 565.3 277.7 Z"
    },
    {
      "d": "M 575.7 499.0 L 619.7 499.0 L 619.7 513.9 L 619.0 796.4 L 575.0 796.4 L 575.7 499.0 Z"
    },
    {
      "d": "M 347.0 789.5 L 346.4 832.3 L 446.0 833.6 L 446.4 808.8 L 446.6 790.9 L 347.0 789.5 Z",
      "label": "WSH",
      "lx": 396.6,
      "ly": 807.5
    },
    {
      "d": "M 446.0 833.6 L 446.4 808.8 L 550.4 810.2 L 550.2 828.4 L 549.8 854.4 L 445.7 853.0 L 446.0 833.6 Z",
      "label": "Debaru",
      "lx": 490.6,
      "ly": 831.7,
      "dest": true
    },
    {
      "d": "M 550.2 828.4 L 549.8 854.4 L 549.6 871.4 L 619.4 872.4 L 620.0 829.4 L 550.2 828.4 Z"
    },
    {
      "d": "M 153.4 48.1 L 229.0 64.9 L 333.4 88.2 L 320.7 144.8 L 140.8 104.7 L 146.3 80.0 L 142.6 79.2 L 130.0 76.4 L 133.9 59.0 L 150.2 62.6 L 153.4 48.1 Z"
    },
    {
      "d": "M 398.7 176.1 L 413.0 34.0 L 457.8 35.8 L 449.4 133.8 L 558.4 157.3 L 550.2 195.1 L 527.8 190.3 L 525.0 203.3 L 398.7 176.1 Z"
    },
    {
      "d": "M 637.1 205.7 L 637.7 132.7 L 599.2 132.3 L 563.8 132.0 L 558.4 157.3 L 550.2 195.1 L 628.3 211.9 L 637.1 205.7 Z"
    },
    {
      "d": "M 366.6 523.0 L 344.7 520.7 L 338.6 577.7 L 360.4 580.1 L 366.6 523.0 Z"
    },
    {
      "d": "M 306.3 210.6 L 302.6 228.1 L 254.8 218.0 L 258.5 200.5 L 306.3 210.6 Z"
    },
    {
      "d": "M 512.1 283.1 L 521.7 285.2 L 517.6 303.8 L 508.0 301.8 L 512.1 283.1 Z"
    },
    {
      "d": "M 620.3 437.4 L 631.1 437.3 L 631.1 449.4 L 620.4 449.4 L 620.3 437.4 Z"
    }
  ],
  "roads": [
    {
      "d": "M 671.9 211.6 L 671.2 255.5",
      "name": "Budafoki út"
    },
    {
      "d": "M 9.6 120.2 L 39.5 126.3 L 47.3 128.0 L 83.0 135.4 L 254.2 171.4 L 259.7 172.7 L 360.3 194.2 L 450.5 213.4 L 633.1 251.8 L 641.2 253.1 L 671.2 255.5",
      "name": "Prielle Kornélia utca",
      "label": true,
      "at": "40%"
    },
    {
      "d": "M 698.3 442.9 L 701.0 312.6 L 700.9 300.7 L 701.3 285.6 L 701.9 242.0",
      "name": "Budafoki út"
    },
    {
      "d": "M 112.8 845.1 L 308.2 887.4 L 631.2 954.6 L 634.4 955.0 L 658.2 957.9",
      "name": "Hauszmann Alajos utca",
      "label": true,
      "at": "46%"
    },
    {
      "d": "M 671.2 255.5 L 688.5 249.3 L 701.9 242.0",
      "name": "Prielle Kornélia utca"
    },
    {
      "d": "M 671.2 255.5 L 671.5 284.8 L 667.1 469.9",
      "name": "Budafoki út"
    },
    {
      "d": "M 690.7 868.9 L 696.2 571.1",
      "name": "Budafoki út"
    },
    {
      "d": "M 696.2 571.1 L 698.3 442.9",
      "name": "Budafoki út"
    },
    {
      "d": "M 687.9 979.2 L 689.4 918.6 L 689.6 909.9 L 690.7 868.9",
      "name": "Budafoki út"
    },
    {
      "d": "M 667.1 469.9 L 661.2 806.5 L 660.1 867.5",
      "name": "Budafoki út",
      "label": true,
      "at": "50%"
    },
    {
      "d": "M 660.1 867.5 L 690.7 868.9",
      "name": "Hauszmann Alajos utca"
    },
    {
      "d": "M 660.1 867.5 L 659.2 917.8 L 658.2 957.9",
      "name": "Budafoki út"
    },
    {
      "d": "M 690.7 868.9 L 722.8 870.2",
      "name": "Hauszmann Alajos utca"
    },
    {
      "d": "M 701.9 242.0 L 703.5 158.8",
      "name": "Budafoki út"
    }
  ],
  "route": [
    [
      450.6,
      213.5
    ],
    [
      448.8,
      230.0
    ],
    [
      447.9,
      245.0
    ],
    [
      444.5,
      268.0
    ],
    [
      441.3,
      283.7
    ],
    [
      433.3,
      332.9
    ],
    [
      426.8,
      375.3
    ],
    [
      410.1,
      476.4
    ],
    [
      405.7,
      503.6
    ],
    [
      403.6,
      523.2
    ],
    [
      399.8,
      560.0
    ],
    [
      397.4,
      612.0
    ],
    [
      328.0,
      608.5
    ],
    [
      326.0,
      700.0
    ],
    [
      325.0,
      774.0
    ],
    [
      503.0,
      777.0
    ],
    [
      505.0,
      799.0
    ]
  ],
  "markers": [
    {
      "key": "gate",
      "x": 447.9,
      "y": 245.0,
      "step": 0,
      "lat": 47.467858,
      "lon": 19.052102
    },
    {
      "key": "turn",
      "x": 397.4,
      "y": 612.0,
      "step": 1
    },
    {
      "key": "entrance",
      "x": 505.0,
      "y": 799.0,
      "step": 2
    }
  ]
}
