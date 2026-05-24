<?php
namespace App\Models;

class Deck implements \JsonSerializable
{
    private array $cards = [];

    public function __construct(array $cards = [])
    {
        if (!empty($cards)) {
            $this->cards = $cards;
        } else {
            $this->initialize();
        }
    }

    public function initialize(): void
    {
        $suits = ['H', 'D', 'C', 'S'];
        $ranks = ['A', '2', '3', '4', '5', '6', '7', '8', '9', '10', 'J', 'Q', 'K'];

        $this->cards = [];
        foreach ($suits as $suit) {
            foreach ($ranks as $rank) {
                $this->cards[] = new Card($suit, $rank);
            }
        }
    }

    public function getLastCard() {
        if (!empty($this->cards)) {
            return end($this->cards);
        }
        return null;
    }

    public function getLastCardInfo() {
        if (!empty($this->cards)) {
            $lastCard = end($this->cards);
            return $lastCard instanceof Card ? $lastCard->jsonSerialize() : null;
        }
        return null;
    }

    public function shuffle(): void
    {
        shuffle($this->cards);
    }

    public function draw(int $count = 1): array
    {
        $drawn = [];
        for ($i = 0; $i < $count; $i++) {
            if (empty($this->cards))
                break;
            $drawn[] = array_shift($this->cards);
        }
        return $drawn;
    }

    public function drawOne(): ?Card
    {
        $drawn = $this->draw(1);
        return $drawn[0] ?? null;
    }

    public function count(): int
    {
        return count($this->cards);
    }

    public function jsonSerialize(): array
    {
        return array_map(fn($c) => $c->jsonSerialize(), $this->cards);
    }

    // Helper to create from JSON/Array state
    public static function fromArray(array $data): self
    {
        $cards = [];
        foreach ($data as $cardData) {
            // Giả sử cardData có format {suit: 'H', rank: 'A'}
            // Cần xử lý kỹ hơn nếu format khác
            if (is_array($cardData)) {
                $cards[] = new Card($cardData['suit'], $cardData['rank']);
            }
        }
        return new self($cards);
    }
}
