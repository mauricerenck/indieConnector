<?php

namespace mauricerenck\IndieConnector;

class Utils
{

    public function hasValidSecret($postBody)
    {
        return isset($postBody['secret']) && $postBody['secret'] === option('mauricerenck.indieConnector.secret', '') && $postBody['secret'] !== '';
    }
}
