// Unter welcher Adresse läuft die Oberfläche?
//  - Elixir-App: direkt unter „/“ (Basis leer)
//  - Nextcloud-App „Mitmachen“: unter „/apps/mitmachen“, je nach Einrichtung der
//    Nextcloud mit „/index.php“ oder einem Unterordner davor.
// Die Basis steht vor allen Seitenadressen und vor „/api“.

export function basisVon(pfad: string): string {
  const treffer = /^(.*?\/apps\/mitmachen)(?=\/|$)/.exec(pfad)
  return treffer ? treffer[1] : ''
}

export const BASIS = basisVon(typeof window === 'undefined' ? '' : window.location.pathname)
