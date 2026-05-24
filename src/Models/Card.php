<?php
namespace App\Models;

class Card implements \JsonSerializable
{
    public string $suit; // H (Cơ), D (Rô), C (Chuồn), S (Bích)
    public string $rank; // A, 2-10, J, Q, K
    public string $color; // Red, Black
    public int $value; // Giá trị để so sánh/ăn bài

    public function __construct(string $suit, string $rank)
    {
        $this->suit = $suit;
        $this->rank = $rank;
        $this->color = in_array($suit, ['H', 'D']) ? 'Red' : 'Black';
        $this->value = $this->calculateValue();
    }

    private function calculateValue(): int
    {
        if (is_numeric($this->rank)) {
            return (int) $this->rank;
        }
        switch ($this->rank) {
            case 'A':
                return 1;
            case 'J':
                return 11;
            case 'Q':
                return 12;
            case 'K':
                return 13;
            default:
                return 0;
        }
    }

    // Xác định xem lá bài này có ăn được lá target không
    public function canEat(Card $target): bool
    {
        // Quy tắc số: Tổng = 10 (A=1, 2-9)
        // A ăn 9, 2 ăn 8, 3 ăn 7, 4 ăn 6, 5 ăn 5
        if ($this->value < 10 && $target->value < 10) {
            return ($this->value + $target->value) === 10;
        }

        // Quy tắc hình và 10: Cùng loại ăn nhau
        if ($this->value >= 10 && $target->value >= 10) {
            return $this->value === $target->value;
        }

        return false;
    }

    public function jsonSerialize(): array
    {
        return [
            'suit' => $this->suit,
            'suit_name' => $this->getSuitName(),
            'rank' => $this->rank,
            'color' => $this->color,
            'code' => $this->rank . $this->suit // e.g., 9H, TC (10 Club)
        ];
    }

    public function getSuitName(): string
    {
        return match ($this->suit) {
            'H' => 'Cơ',
            'D' => 'Rô',
            'C' => 'Chuồn',
            'S' => 'Bích',
            default => $this->suit,
        };
    }

    public function __toString(): string
    {
        return $this->rank . ' ' . $this->getSuitName();
    }
}
