package rabbitmq

import "time"

// Backoff é a espera crescente entre as tentativas de reconexão: começa em Initial, dobra a cada
// tentativa e para em Max.
type Backoff struct {
	Initial time.Duration
	Max     time.Duration
}

// Delay é a espera antes da tentativa seguinte, contando a primeira falha como attempt 0.
func (b Backoff) Delay(attempt int) time.Duration {
	delay := b.Initial
	for range attempt {
		if delay >= b.Max/2 {
			return b.Max
		}
		delay *= 2
	}
	return min(delay, b.Max)
}
