<?php
namespace App\Models;

class Player implements \JsonSerializable
{
    public int $id;
    public string $name;
    public array $hand = []; // Array of Card objects
    public array $eatenCards = []; // Array of Card objects
    public int $score = 0;
    public int $position; // 0, 1, 2, 3

    public function __construct(int $id, string $name, int $position = 0)
    {
        $this->id = $id;
        $this->name = $name;
        $this->position = $position;
    }

    public function addCardToHand(Card $card): void
    {
        $this->hand[] = $card;
    }

    public function removeCardFromHand(int $index): ?Card
    {
        if (isset($this->hand[$index])) {
            $card = $this->hand[$index];
            array_splice($this->hand, $index, 1);
            return $card;
        }
        return null;
    }

    public function eatCard(Card $myCard, Card $targetCard): void
    {
        $this->eatenCards[] = $myCard;
        $this->eatenCards[] = $targetCard;
        // Tính điểm ngay hoặc tính sau
    }

    public function calculateScore(int $numPlayers): int
    {
        $score = 0;
        foreach ($this->eatenCards as $card) {
            if ($card->color === 'Red') {
                if ($card->rank === 'A') {
                    $score += 20;
                } elseif ($card->rank === '9') {
                    $score += 10;
                } elseif (in_array($card->rank, ['10', 'J', 'Q', 'K'])) {
                    $score += 10;
                } elseif (is_numeric($card->rank)) {
                    $score += (int) $card->rank;
                }
            } elseif ($card->color === 'Black' && $card->rank === 'A') {
                // Át đen: 5 điểm nếu chơi 2 hoặc 4 người. 3 người không tính Át đen.
                if ($numPlayers == 2 || $numPlayers == 4) {
                    $score += 5;
                }
            }
        }
        $this->score = $score;
        return $score;
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'hand' => array_map(fn($c) => $c->jsonSerialize(), $this->hand),
            'eatenCards' => array_map(fn($c) => $c->jsonSerialize(), $this->eatenCards),
            'score' => $this->score,
            'position' => $this->position
        ];
    }
}
