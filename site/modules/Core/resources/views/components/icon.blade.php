@props(['name', 'solid' => false])
@svg('heroicon-'.($solid ? 's' : 'o').'-'.$name, ['class' => 'icon '.$attributes->get('class', ''), 'aria-hidden' => 'true'])
