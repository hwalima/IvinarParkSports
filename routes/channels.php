<?php

use Illuminate\Support\Facades\Broadcast;

/*
| Private channels need a rule here. The live channels are public and need
| none: unit.{id} and meet.{event}.public carry only "this changed" pings,
| and display.{token} is named by the screen's secret token.
*/
Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});
