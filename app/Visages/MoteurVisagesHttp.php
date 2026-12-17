<?php
declare(strict_types=1);

namespace EsmaPhotos\Visages;

/** Parle au service Python sur 127.0.0.1 (adresse réglée dans la section [visage] de esma-photos.ini). */
final class MoteurVisagesHttp implements MoteurVisages
{
    public function __construct(private readonly string $adresse = 'http://127.0.0.1:8765', private readonly int $delai = 20)
    {
    }

    public function rechercher(array $images): array
    {
        $reponse = $this->appeler('/rechercher', $images);
        return [
            'sures' => $this->photos($reponse['sures'] ?? []),
            'possibles' => $this->photos($reponse['possibles'] ?? []),
            'bloque' => (bool) ($reponse['bloque'] ?? false),
        ];
    }

    public function retirer(array $images): array
    {
        $reponse = $this->appeler('/retirer', $images);
        $empreintes = [];
        foreach ((array) ($reponse['empreintes'] ?? []) as $modele => $base64) {
            $octets = base64_decode((string) $base64, true);
            if (is_string($modele) && $octets !== false) {
                $empreintes[$modele] = $octets;
            }
        }
        return ['visages' => array_map('intval', (array) ($reponse['visages'] ?? [])), 'empreintes' => $empreintes];
    }

    public function semblables(int $visageId): array
    {
        // Sous une photo, on n'attend pas : si le service traîne, on montre d'autres photos à la place.
        [$statut, $reponse] = $this->requete('POST', '/semblables', json_encode(['visage_id' => $visageId], JSON_THROW_ON_ERROR), 3);
        if ($statut !== 200) {
            throw new MoteurIndisponible("Le service de recherche a répondu $statut.");
        }
        return $this->photos($reponse['sures'] ?? []);
    }

    public function etat(): ?array
    {
        try {
            return $this->requete('GET', '/etat', null)[1];
        } catch (MoteurIndisponible) {
            return null;
        }
    }

    private function appeler(string $chemin, array $images): array
    {
        [$statut, $reponse] = $this->requete('POST', $chemin, json_encode(['images' => array_map('base64_encode', $images)], JSON_THROW_ON_ERROR));
        if ($statut === 422) {
            $raison = (string) ($reponse['erreur'] ?? '');
            throw new SelfieRefuse(in_array($raison, SelfieRefuse::CODES, true) ? $raison : 'image_illisible');
        }
        if ($statut !== 200) {
            throw new MoteurIndisponible("Le service de recherche a répondu $statut.");
        }
        return $reponse;
    }

    /** @return array{0:int, 1:array} */
    private function requete(string $methode, string $chemin, ?string $corps, ?int $delai = null): array
    {
        $curl = curl_init(rtrim($this->adresse, '/') . $chemin);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $methode,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => $delai ?? $this->delai,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
        ] + ($corps !== null ? [CURLOPT_POSTFIELDS => $corps] : []));
        $texte = curl_exec($curl);
        $statut = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $erreur = curl_error($curl);
        $donnees = is_string($texte) ? json_decode($texte, true) : null;
        if ($texte === false || !is_array($donnees)) {
            throw new MoteurIndisponible('Service de recherche injoignable : ' . ($erreur ?: 'réponse illisible'));
        }
        return [$statut, $donnees];
    }

    private function photos(array $liste): array
    {
        return array_values(array_map(static fn (array $p): array => ['photo_id' => (int) $p['photo_id'], 'score' => (float) $p['score']], array_filter($liste, 'is_array')));
    }
}
